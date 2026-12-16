<?php

namespace App\Modules\Platform\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Enums\Severity;
use App\Modules\Platform\Models\PlatformAdmin;
use App\Modules\Platform\Support\AdminLoginState;
use App\Modules\Platform\Support\AuditLogger;
use App\Modules\Platform\Support\TwoFactorAuthenticator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Süper admin girişinin ikinci adımı. İki adımlı doğrulama kurulmamışsa önce kurulum yapılır;
 * kurulmadan panel açılmaz.
 */
class TwoFactorController extends Controller
{
    public function __construct(
        private readonly AdminLoginState $state,
        private readonly TwoFactorAuthenticator $twoFactor,
        private readonly AuditLogger $audit,
    ) {}

    public function showChallenge(): View|RedirectResponse
    {
        $admin = $this->state->pendingAdmin();

        if ($admin === null) {
            return redirect()->route('admin.login');
        }

        if (! $admin->hasConfirmedTwoFactor()) {
            return redirect()->route('admin.two-factor.setup');
        }

        return view('admin.auth.two-factor-challenge');
    }

    public function verifyChallenge(Request $request): RedirectResponse
    {
        $admin = $this->state->pendingAdmin();

        if ($admin === null || ! $admin->hasConfirmedTwoFactor()) {
            return redirect()->route('admin.login');
        }

        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:10', 'required_without:recovery_code'],
            'recovery_code' => ['nullable', 'string', 'max:20'],
        ]);

        $valid = filled($data['code'] ?? null)
            ? $this->twoFactor->verify($admin->two_factor_secret, $data['code'], 'admin:'.$admin->getKey())
            : $this->consumeRecoveryCode($admin, (string) $data['recovery_code']);

        if (! $valid) {
            $this->state->registerFailure($admin);
            $this->audit->log('auth.admin_two_factor_failed', $admin, $admin, severity: Severity::Warning);

            if ($admin->fresh()?->isLocked()) {
                $this->state->clearPending();

                return redirect()->route('admin.login')
                    ->withErrors(['email' => __('Çok fazla hatalı deneme yapıldı. Lütfen daha sonra tekrar deneyin.')]);
            }

            return back()->withErrors(['code' => __('Doğrulama kodu geçersiz.')]);
        }

        $this->state->completeLogin($admin, $request);

        return redirect()->intended(route('admin.dashboard'));
    }

    public function showSetup(Request $request): View|RedirectResponse
    {
        $admin = $this->state->pendingAdmin();

        if ($admin === null) {
            return redirect()->route('admin.login');
        }

        if ($admin->hasConfirmedTwoFactor()) {
            return redirect()->route('admin.two-factor.challenge');
        }

        $secret = $request->session()->get('admin_2fa.setup_secret');
        if (! is_string($secret)) {
            $secret = $this->twoFactor->generateSecret();
            $request->session()->put('admin_2fa.setup_secret', $secret);
        }

        return view('admin.auth.two-factor-setup', [
            'qrCode' => $this->twoFactor->qrCodeSvg($admin->email, $secret),
            'secret' => $secret,
        ]);
    }

    public function confirmSetup(Request $request): RedirectResponse|View
    {
        $admin = $this->state->pendingAdmin();
        $secret = $request->session()->get('admin_2fa.setup_secret');

        if ($admin === null || $admin->hasConfirmedTwoFactor() || ! is_string($secret)) {
            return redirect()->route('admin.login');
        }

        $data = $request->validate(['code' => ['required', 'string', 'max:10']]);

        if (! $this->twoFactor->verify($secret, $data['code'], 'admin:'.$admin->getKey())) {
            $this->state->registerFailure($admin);

            return back()->withErrors(['code' => __('Doğrulama kodu geçersiz. Uygulamadaki güncel kodu girin.')]);
        }

        $recoveryCodes = $this->twoFactor->generateRecoveryCodes((int) config('platform.admin_auth.recovery_code_count', 8));

        $admin->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => $recoveryCodes,
            'two_factor_confirmed_at' => now(),
        ])->save();

        $request->session()->forget('admin_2fa.setup_secret');
        $this->audit->log('auth.admin_two_factor_enabled', $admin, $admin);
        $this->state->completeLogin($admin, $request);

        // Kurtarma kodları yalnızca bu ekranda, bir kez gösterilir.
        return view('admin.auth.recovery-codes', ['recoveryCodes' => $recoveryCodes]);
    }

    private function consumeRecoveryCode(PlatformAdmin $admin, string $code): bool
    {
        $code = mb_strtoupper(trim($code));
        $codes = $admin->two_factor_recovery_codes ?? [];

        foreach ($codes as $index => $stored) {
            if (hash_equals($stored, $code)) {
                unset($codes[$index]);
                $admin->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();
                $this->audit->log('auth.admin_recovery_code_used', $admin, $admin, ['remaining' => count($codes)], Severity::Warning);

                return true;
            }
        }

        return false;
    }
}
