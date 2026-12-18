<?php

namespace App\Modules\Provisioning\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Enums\BillingCycle;
use App\Modules\Platform\Enums\BusinessType;
use App\Modules\Platform\Enums\RegistrationStatus;
use App\Modules\Platform\Models\RegistrationRequest;
use App\Modules\Platform\Models\SubscriptionPlan;
use App\Modules\Provisioning\Exceptions\NoDatabaseServerAvailable;
use App\Modules\Provisioning\Exceptions\RegistrationVerificationFailed;
use App\Modules\Provisioning\Support\RegistrationService;
use App\Modules\Provisioning\Support\SubdomainRules;
use App\Modules\Provisioning\Support\TurnstileVerifier;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Self-service işletme kaydı (ana alan adında). Yalnızca registration.enabled açıkken çalışır.
 *
 * Akış: form → e-posta kodu → doğrulama → otomatik kurulum → durum sayfası. Talep, oturumda
 * tutulan kimlikle eşleşmeyen tarayıcıdan doğrulanamaz.
 */
class RegistrationController extends Controller
{
    private const SESSION_KEY = 'registration_uuid';

    public function __construct(
        private readonly RegistrationService $registrations,
        private readonly TurnstileVerifier $turnstile,
    ) {}

    public function create(): View
    {
        return view('public.registration.create', [
            'plans' => SubscriptionPlan::query()->where('is_active', true)->where('is_public', true)->orderBy('sort_order')->get(),
            'businessTypes' => BusinessType::cases(),
            'billingCycles' => BillingCycle::cases(),
            'domain' => config('platform.domain'),
            'turnstileSiteKey' => $this->turnstile->enabled() ? config('platform.turnstile.site_key') : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $limiterKey = 'registration-submit|'.$request->ip();
        $max = (int) config('platform.registration.max_requests_per_hour', 5);

        if (RateLimiter::tooManyAttempts($limiterKey, $max)) {
            throw ValidationException::withMessages([
                'email' => 'Çok fazla kayıt denemesi yapıldı. Lütfen '.ceil(RateLimiter::availableIn($limiterKey) / 60).' dakika sonra tekrar deneyin.',
            ]);
        }

        $request->merge([
            'subdomain' => SubdomainRules::normalize($request->input('subdomain')),
            'email' => mb_strtolower(trim((string) $request->input('email'))),
        ]);

        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:255'],
            'business_type' => ['required', Rule::enum(BusinessType::class)],
            'contact_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:191'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ()-]{10,20}$/'],
            'city' => ['nullable', 'string', 'max:100'],
            'subdomain' => [...SubdomainRules::rules(), $this->notReservedByOpenRequest()],
            'plan_code' => ['nullable', Rule::exists('master.subscription_plans', 'code')->where('is_active', true)->where('is_public', true)],
            'billing_cycle' => ['nullable', Rule::enum(BillingCycle::class)],
            'terms' => ['accepted'],
            'kvkk' => ['accepted'],
        ], SubdomainRules::messages() + [
            'phone.regex' => 'Telefon numarası geçersiz.',
            'terms.accepted' => 'Kullanım koşullarını kabul etmelisiniz.',
            'kvkk.accepted' => 'KVKK aydınlatma metnini okuduğunuzu onaylamalısınız.',
        ], [
            'business_name' => 'işletme adı',
            'contact_name' => 'ad soyad',
            'subdomain' => 'alt alan adı',
        ]);

        if (! $this->turnstile->verify($request->input('cf-turnstile-response'), $request->ip())) {
            throw ValidationException::withMessages(['captcha' => 'Robot doğrulaması başarısız. Lütfen tekrar deneyin.']);
        }

        RateLimiter::hit($limiterKey, 3600);

        $registration = $this->registrations->submit($data, $request->ip(), $request->userAgent());
        $request->session()->put(self::SESSION_KEY, $registration->uuid);

        return redirect()->route('registration.verify', $registration);
    }

    public function showVerify(Request $request, RegistrationRequest $registration): View|RedirectResponse
    {
        $this->authorizeSession($request, $registration);

        if ($registration->status !== RegistrationStatus::PendingVerification) {
            return redirect()->route('registration.status', $registration);
        }

        return view('public.registration.verify', [
            'registration' => $registration,
            'ttlMinutes' => (int) config('platform.registration.code_ttl_minutes', 15),
        ]);
    }

    public function verify(Request $request, RegistrationRequest $registration): RedirectResponse
    {
        $this->authorizeSession($request, $registration);

        $data = $request->validate(['code' => ['required', 'digits:6']], [], ['code' => 'doğrulama kodu']);

        try {
            $this->registrations->verify($registration, $data['code']);
        } catch (RegistrationVerificationFailed $e) {
            $registration->refresh();

            if ($registration->status !== RegistrationStatus::PendingVerification) {
                return redirect()->route('registration.status', $registration)->withErrors(['code' => $e->getMessage()]);
            }

            return back()->withErrors(['code' => $e->getMessage()]);
        } catch (NoDatabaseServerAvailable $e) {
            Log::critical('Self-service kayıt: veritabanı sunucusu yok.', ['registration' => $registration->uuid]);

            return back()->withErrors(['code' => 'Kurulum şu anda başlatılamadı. Ekibimiz bilgilendirildi, lütfen daha sonra tekrar deneyin.']);
        }

        return redirect()->route('registration.status', $registration);
    }

    public function resend(Request $request, RegistrationRequest $registration): RedirectResponse
    {
        $this->authorizeSession($request, $registration);

        $key = 'registration-resend|'.$registration->uuid;

        if (RateLimiter::tooManyAttempts($key, 3)) {
            return back()->withErrors(['code' => 'Çok sık kod istediniz. Lütfen biraz sonra tekrar deneyin.']);
        }

        RateLimiter::hit($key, 900);

        try {
            $this->registrations->sendCode($registration);
        } catch (RegistrationVerificationFailed $e) {
            return redirect()->route('registration.status', $registration)->withErrors(['code' => $e->getMessage()]);
        }

        return back()->with('status', 'Yeni doğrulama kodu e-posta adresinize gönderildi.');
    }

    public function status(Request $request, RegistrationRequest $registration): View
    {
        $this->authorizeSession($request, $registration);

        $registration->load('tenant');

        return view('public.registration.status', [
            'registration' => $registration,
            'tenant' => $registration->tenant,
        ]);
    }

    private function authorizeSession(Request $request, RegistrationRequest $registration): void
    {
        abort_unless(hash_equals((string) $request->session()->get(self::SESSION_KEY), $registration->uuid), 404);
    }

    private function notReservedByOpenRequest(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $taken = RegistrationRequest::query()
                ->where('requested_subdomain', $value)
                ->whereIn('status', RegistrationService::OPEN_STATUSES)
                ->where('expires_at', '>', now())
                ->exists();

            if ($taken) {
                $fail('Bu alt alan adı için bekleyen bir kayıt var.');
            }
        };
    }
}
