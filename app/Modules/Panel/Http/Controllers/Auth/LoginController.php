<?php

namespace App\Modules\Panel\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Panel\Support\PanelAccess;
use App\Modules\Panel\Support\PanelLoginState;
use App\Modules\Panel\Support\PanelSession;
use App\Modules\Platform\Enums\Severity;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\AuditLogger;
use App\Modules\Tenancy\Http\Middleware\IdentifyTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * İşletme paneli girişi (işletmenin kendi adresinde). İki adımlı doğrulama açık kullanıcıda
 * parola doğruysa oturum açılmaz, kod adımına geçilir.
 */
class LoginController extends Controller
{
    public function __construct(
        private readonly PanelAccess $access,
        private readonly PanelLoginState $state,
        private readonly PanelSession $session,
        private readonly ActivityLogger $activity,
        private readonly AuditLogger $audit,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        if (Auth::guard('web')->check() && $request->session()->get(PanelSession::TENANT_KEY) === IdentifyTenant::tenant($request)->uuid) {
            return redirect()->route('panel.dashboard');
        }

        return view('panel.auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = IdentifyTenant::tenant($request);
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:191'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['nullable', 'boolean'],
        ], [], ['email' => 'e-posta', 'password' => 'parola']);

        $user = User::query()->where('email', mb_strtolower(trim($data['email'])))->first();

        if ($user !== null && $this->state->isLocked($user)) {
            $this->activity->log('auth.login_blocked_locked', userId: (int) $user->id);

            return $this->fail('Çok fazla hatalı deneme yapıldı. Lütfen daha sonra tekrar deneyin.');
        }

        if ($user === null || ! Hash::check($data['password'], $user->password)) {
            $locked = $user !== null && $this->state->registerFailure($user, $tenant);
            $this->activity->log($locked ? 'auth.locked' : 'auth.login_failed', null, null, ['email' => mb_strtolower($data['email'])], userId: $user?->id);

            if ($user !== null && ! $this->access->membership($user, $tenant)) {
                // Başka işletmenin kullanıcısı bu adreste deneniyor: platform günlüğüne uyarı.
                $this->audit->log('auth.foreign_tenant_login_attempt', $user, $tenant, [], Severity::Warning, $tenant->id);
            }

            return $this->fail('E-posta veya parola hatalı.');
        }

        if (($reason = $this->access->denialReason($user, $tenant)) !== null) {
            $this->activity->log('auth.login_denied', null, null, ['reason' => $reason], userId: (int) $user->id);

            if ($this->access->membership($user, $tenant) === null) {
                $this->audit->log('auth.foreign_tenant_login_attempt', $user, $tenant, [], Severity::Warning, $tenant->id);

                // Var olmayan hesapla aynı yanıt: e-postanın başka işletmede kayıtlı olduğu belli olmaz.
                return $this->fail('E-posta veya parola hatalı.');
            }

            return $this->fail($reason);
        }

        $remember = (bool) ($data['remember'] ?? false);

        if ($user->two_factor_confirmed_at !== null) {
            $request->session()->regenerate();
            $this->state->startPending($user, $tenant, $remember);

            return redirect()->route('panel.two-factor.challenge');
        }

        $this->session->login($request, $user, $tenant, $remember);

        return redirect()->intended(route('panel.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = Auth::guard('web')->user();

        if ($user instanceof User) {
            $this->activity->log('auth.logout', userId: (int) $user->getKey());
        }

        $this->session->logout($request);

        return redirect()->route('panel.login');
    }

    private function fail(string $message): RedirectResponse
    {
        return back()->withErrors(['email' => $message])->onlyInput('email');
    }
}
