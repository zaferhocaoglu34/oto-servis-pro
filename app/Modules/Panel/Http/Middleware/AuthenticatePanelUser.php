<?php

namespace App\Modules\Panel\Http\Middleware;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Panel\Support\PanelAccess;
use App\Modules\Panel\Support\PanelSession;
use App\Modules\Platform\Enums\Severity;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\AuditLogger;
use App\Modules\Tenancy\Http\Middleware\IdentifyTenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * İşletme paneli koruması. Her istekte:
 *  - oturum bu işletmede açılmış mı (değilse oturum kapatılır, olay günlüğe yazılır),
 *  - kullanıcının hâlâ erişimi var mı (üyelik, personel kaydı, işletme durumu),
 *  - işletme iki adımlı doğrulamayı zorunlu kıldıysa kurulmuş mu,
 *  - işletme askıda/iptalse veri değiştiren istek engellenir.
 * Geçerli personel ve şube isteğe eklenir.
 */
class AuthenticatePanelUser
{
    /** İki adımlı doğrulama zorunluyken kurulmadan da açılabilen rotalar. */
    private const TWO_FACTOR_SETUP_ROUTES = ['panel.profile.two-factor', 'panel.profile.two-factor.enable', 'panel.logout'];

    /** Askı/iptalde de çalışan veri değiştiren rotalar. */
    private const ALLOWED_WHEN_RESTRICTED = ['panel.logout', 'panel.branch.switch'];

    public function __construct(
        private readonly PanelAccess $access,
        private readonly PanelSession $session,
        private readonly TenantSettings $settings,
        private readonly ActivityLogger $activity,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = IdentifyTenant::tenant($request);
        $guard = Auth::guard('web');
        $user = $guard->user();

        if (! $user instanceof User) {
            return $this->toLogin($request);
        }

        $sessionTenant = $request->session()->get(PanelSession::TENANT_KEY);

        if ($sessionTenant === null && $guard->viaRemember()) {
            // "Beni hatırla" ile yeniden açılan oturum; erişim aşağıda yeniden doğrulanır.
            $request->session()->put(PanelSession::TENANT_KEY, $tenant->uuid);
            $sessionTenant = $tenant->uuid;
        }

        if ($sessionTenant !== $tenant->uuid) {
            $this->audit->log('auth.tenant_session_mismatch', $user, $tenant, [
                'session_tenant' => $sessionTenant,
                'requested_tenant' => $tenant->uuid,
            ], Severity::Warning, $tenant->id);
            $this->activity->log('auth.session_mismatch', null, null, ['session_tenant' => $sessionTenant], userId: (int) $user->getKey());
            $this->session->logout($request);

            return $this->toLogin($request);
        }

        if (($reason = $this->access->denialReason($user, $tenant)) !== null) {
            $this->session->logout($request);

            return $this->toLogin($request, $reason);
        }

        /** @var Employee $employee */
        $employee = $this->access->employee($user);
        $request->attributes->set('employee', $employee);
        $request->attributes->set('branch', $this->currentBranch($request, $employee));

        if ($this->settings->bool(TenantSettings::REQUIRE_TWO_FACTOR) && $user->two_factor_confirmed_at === null
            && ! $request->routeIs(...self::TWO_FACTOR_SETUP_ROUTES)) {
            return redirect()->route('panel.profile.two-factor')
                ->with('warning', 'İşletmeniz iki adımlı doğrulamayı zorunlu kıldı. Devam etmek için kurun.');
        }

        $restricted = $this->access->isRestricted($tenant);

        if ($restricted && ! $request->isMethodSafe() && ! $request->routeIs(...self::ALLOWED_WHEN_RESTRICTED)) {
            abort(403, 'İşletme hesabı askıda veya iptal edilmiş; değişiklik yapılamaz.');
        }

        View::share('currentEmployee', $employee);
        View::share('currentBranch', $request->attributes->get('branch'));
        View::share('panelRestricted', $restricted);

        return $next($request);
    }

    private function currentBranch(Request $request, Employee $employee): ?Branch
    {
        $query = PanelAccess::seesAllBranches($employee)
            ? Branch::query()->where('is_active', true)
            : $employee->branches()->where('is_active', true);

        $selected = $request->session()->get(PanelSession::BRANCH_KEY);
        $branch = $selected !== null ? (clone $query)->whereKey($selected)->first() : null;

        if ($branch === null) {
            $branch = (clone $query)->orderByDesc('is_default')->orderBy('branches.id')->first();
            $request->session()->put(PanelSession::BRANCH_KEY, $branch?->getKey());
        }

        return $branch;
    }

    private function toLogin(Request $request, ?string $message = null): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message ?? 'Oturum açmanız gerekiyor.'], 401);
        }

        $redirect = redirect()->guest(route('panel.login'));

        return $message === null ? $redirect : $redirect->withErrors(['email' => $message]);
    }
}
