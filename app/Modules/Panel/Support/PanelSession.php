<?php

namespace App\Modules\Panel\Support;

use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\MembershipService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Panel oturumunun açılması ve kapatılması. Oturum hangi işletmede açıldıysa o işletmenin
 * kimliğini taşır; her istekte adresteki işletmeyle karşılaştırılır.
 */
class PanelSession
{
    public const TENANT_KEY = 'panel.tenant_uuid';

    public const BRANCH_KEY = 'panel.branch_id';

    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly MembershipService $memberships,
    ) {}

    public function login(Request $request, User $user, Tenant $tenant, bool $remember): void
    {
        $guard = Auth::guard('web');
        $guard->setRememberDuration((int) config('platform.panel_auth.remember_days', 14) * 24 * 60);
        $guard->login($user, $remember);

        $request->session()->regenerate();
        $request->session()->put(self::TENANT_KEY, $tenant->uuid);

        $user->forceFill([
            'failed_login_count' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        $this->memberships->touchAccess($tenant, (int) $user->getKey());
        $this->activity->log('auth.login', null, null, ['remember' => $remember], Employee::query()->where('user_id', $user->getKey())->first(), (int) $user->getKey());
    }

    public function logout(Request $request): void
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
