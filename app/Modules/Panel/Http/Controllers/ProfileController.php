<?php

namespace App\Modules\Panel\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\TwoFactorAuthenticator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Profil: ad/telefon, parola değiştirme, iki adımlı doğrulama, diğer oturumları kapatma.
 * Hesap (master) tüm işletmelerde ortaktır; parola ve 2FA her işletmede geçerlidir.
 */
class ProfileController extends Controller
{
    private const SETUP_SECRET = 'panel_2fa.setup_secret';

    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly TwoFactorAuthenticator $twoFactor,
        private readonly TenantSettings $settings,
    ) {}

    public function edit(Request $request): View
    {
        return view('panel.profile.edit', ['user' => $this->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ()-]{10,20}$/'],
        ], ['phone.regex' => 'Telefon numarası geçersiz.'], ['name' => 'ad soyad']);

        $user = $this->user();
        $old = $user->only(['name', 'phone']);
        $user->forceFill($data)->save();

        /** @var Employee $employee */
        $employee = $request->attributes->get('employee');
        [$first, $last] = $this->splitName($data['name']);
        $employee->forceFill(['first_name' => $first, 'last_name' => $last, 'phone' => $data['phone'] ?? null])->save();

        $this->activity->log('profile.updated', $employee, $old, $data);

        return back()->with('status', 'Profiliniz güncellendi.');
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(10)->letters()->mixedCase()->numbers()],
        ], [], ['current_password' => 'mevcut parola', 'password' => 'yeni parola']);

        $this->user()->forceFill(['password' => $data['password']])->save();

        // Diğer cihazlardaki oturumlar parola özeti değiştiği için bir sonraki istekte kapanır;
        // bu oturumun özeti AuthenticateSession tarafından yanıt sonunda güncellenir.
        $request->session()->put('password_hash_web', $this->user()->getAuthPassword());
        $this->activity->log('auth.password_changed');

        return back()->with('status', 'Parolanız değiştirildi. Diğer cihazlardaki oturumlar kapatıldı.');
    }

    public function logoutOtherSessions(Request $request): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'current_password:web']], [], ['password' => 'parola']);

        Auth::guard('web')->logoutOtherDevices($data['password']);
        $this->activity->log('auth.other_sessions_closed');

        return back()->with('status', 'Diğer cihazlardaki oturumlar kapatıldı.');
    }

    public function twoFactor(Request $request): View
    {
        $user = $this->user();
        $secret = null;
        $qr = null;

        if ($user->two_factor_confirmed_at === null) {
            $secret = $request->session()->get(self::SETUP_SECRET) ?? $this->twoFactor->generateSecret();
            $request->session()->put(self::SETUP_SECRET, $secret);
            $qr = $this->twoFactor->qrCodeSvg($user->email, $secret);
        }

        return view('panel.profile.two-factor', [
            'user' => $user,
            'secret' => $secret,
            'qr' => $qr,
            'required' => $this->settings->bool(TenantSettings::REQUIRE_TWO_FACTOR),
            'recoveryCodes' => $request->session()->get('panel_2fa.new_recovery_codes'),
        ]);
    }

    public function enableTwoFactor(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:10']], [], ['code' => 'kod']);
        $user = $this->user();
        $secret = $request->session()->get(self::SETUP_SECRET);

        if (! is_string($secret) || ! $this->twoFactor->verify($secret, $data['code'], 'user:'.$user->id)) {
            return back()->withErrors(['code' => 'Kod hatalı. Uygulamadaki güncel kodu girin.']);
        }

        $codes = $this->twoFactor->generateRecoveryCodes((int) config('platform.admin_auth.recovery_code_count', 8));

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => $codes,
            'two_factor_confirmed_at' => now(),
        ])->save();

        $request->session()->forget(self::SETUP_SECRET);
        $this->activity->log('auth.two_factor_enabled');

        return redirect()->route('panel.profile.two-factor')
            ->with('status', 'İki adımlı doğrulama açıldı. Kurtarma kodlarınızı güvenli bir yerde saklayın.')
            ->with('panel_2fa.new_recovery_codes', $codes);
    }

    public function disableTwoFactor(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password:web']], [], ['password' => 'parola']);

        if ($this->settings->bool(TenantSettings::REQUIRE_TWO_FACTOR)) {
            return back()->withErrors(['password' => 'İşletmeniz iki adımlı doğrulamayı zorunlu kıldığı için kapatılamaz.']);
        }

        $this->user()->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $this->activity->log('auth.two_factor_disabled');

        return back()->with('status', 'İki adımlı doğrulama kapatıldı.');
    }

    private function user(): User
    {
        $user = Auth::guard('web')->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    /** @return array{0: string, 1: string} */
    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [$name];
        $last = count($parts) > 1 ? array_pop($parts) : '';

        return [implode(' ', $parts), $last];
    }
}
