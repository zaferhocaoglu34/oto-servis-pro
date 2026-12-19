<?php

namespace App\Modules\Panel\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Panel\Support\PanelAccess;
use App\Modules\Panel\Support\PanelLoginState;
use App\Modules\Panel\Support\PanelSession;
use App\Modules\Platform\Support\TwoFactorAuthenticator;
use App\Modules\Tenancy\Http\Middleware\IdentifyTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Panel girişinin ikinci adımı: doğrulama uygulaması kodu veya kurtarma kodu.
 */
class TwoFactorChallengeController extends Controller
{
    public function __construct(
        private readonly PanelLoginState $state,
        private readonly PanelSession $session,
        private readonly PanelAccess $access,
        private readonly TwoFactorAuthenticator $twoFactor,
        private readonly ActivityLogger $activity,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        if ($this->state->pending(IdentifyTenant::tenant($request)) === null) {
            return redirect()->route('panel.login');
        }

        return view('panel.auth.two-factor-challenge');
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = IdentifyTenant::tenant($request);
        $pending = $this->state->pending($tenant);

        if ($pending === null) {
            return redirect()->route('panel.login')->withErrors(['email' => 'Doğrulama süresi doldu, yeniden giriş yapın.']);
        }

        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:20'],
            'recovery_code' => ['nullable', 'string', 'max:20'],
        ]);

        $user = $pending['user'];
        $valid = false;

        if (filled($data['code'] ?? null)) {
            $valid = $this->twoFactor->verify((string) $user->two_factor_secret, (string) $data['code'], 'user:'.$user->id);
        } elseif (filled($data['recovery_code'] ?? null)) {
            $codes = (array) $user->two_factor_recovery_codes;
            $given = strtoupper(trim((string) $data['recovery_code']));
            $index = array_search($given, $codes, true);

            if ($index !== false) {
                unset($codes[$index]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();
                $this->activity->log('auth.recovery_code_used', userId: (int) $user->id);
                $valid = true;
            }
        }

        if (! $valid) {
            $locked = $this->state->registerFailure($user, $tenant);
            $this->activity->log('auth.two_factor_failed', userId: (int) $user->id);

            if ($locked) {
                $this->state->clearPending();

                return redirect()->route('panel.login')->withErrors(['email' => 'Çok fazla hatalı deneme yapıldı. Lütfen daha sonra tekrar deneyin.']);
            }

            return back()->withErrors(['code' => 'Kod hatalı.']);
        }

        if (($reason = $this->access->denialReason($user, $tenant)) !== null) {
            $this->state->clearPending();

            return redirect()->route('panel.login')->withErrors(['email' => $reason]);
        }

        $this->state->clearPending();
        $this->session->login($request, $user, $tenant, $pending['remember']);

        return redirect()->intended(route('panel.dashboard'));
    }
}
