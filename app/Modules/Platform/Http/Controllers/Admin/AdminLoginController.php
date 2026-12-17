<?php

namespace App\Modules\Platform\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Enums\Severity;
use App\Modules\Platform\Models\PlatformAdmin;
use App\Modules\Platform\Support\AdminLoginState;
use App\Modules\Platform\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * Süper admin girişinin birinci adımı (e-posta + şifre). Başarılı olursa oturum açılmaz;
 * yalnızca iki adımlı doğrulama adımına geçilir.
 */
class AdminLoginController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AdminLoginState $state,
    ) {}

    public function show(): View|RedirectResponse
    {
        if (Auth::guard('admin')->check()) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:191'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $admin = PlatformAdmin::query()->where('email', mb_strtolower(trim($credentials['email'])))->first();

        if ($admin?->isLocked()) {
            $this->audit->log('auth.admin_login_blocked_locked', $admin, $admin, severity: Severity::Warning);

            return $this->fail(__('Çok fazla hatalı deneme yapıldı. Lütfen daha sonra tekrar deneyin.'));
        }

        if ($admin === null || ! $admin->is_active || ! Hash::check($credentials['password'], $admin->password)) {
            if ($admin !== null) {
                $this->state->registerFailure($admin);
            }
            $this->audit->log('auth.admin_login_failed', $admin, $admin, ['email' => $credentials['email']], Severity::Warning);

            return $this->fail(__('E-posta veya şifre hatalı.'));
        }

        if (! $admin->allowsIp($request->ip())) {
            $this->audit->log('auth.admin_ip_denied', $admin, $admin, severity: Severity::Critical);

            return $this->fail(__('Bu IP adresinden giriş izni yok.'));
        }

        $request->session()->regenerate();
        $this->state->startPending($admin);

        return $admin->hasConfirmedTwoFactor()
            ? redirect()->route('admin.two-factor.challenge')
            : redirect()->route('admin.two-factor.setup');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $admin = Auth::guard('admin')->user();

        Auth::guard('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($admin instanceof PlatformAdmin) {
            $this->audit->log('auth.admin_logout', $admin, $admin);
        }

        return redirect()->route('admin.login');
    }

    private function fail(string $message): RedirectResponse
    {
        return back()->withErrors(['email' => $message])->onlyInput('email');
    }
}
