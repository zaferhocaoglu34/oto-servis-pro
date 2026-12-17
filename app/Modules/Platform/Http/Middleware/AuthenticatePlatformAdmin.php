<?php

namespace App\Modules\Platform\Http\Middleware;

use App\Modules\Platform\Enums\Severity;
use App\Modules\Platform\Models\PlatformAdmin;
use App\Modules\Platform\Support\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Süper admin paneli koruması. Her istekte oturumun yanında hesabın hâlâ aktif,
 * kilitsiz, 2FA'lı ve IP kısıtına uygun olduğu yeniden kontrol edilir.
 */
class AuthenticatePlatformAdmin
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $admin = Auth::guard('admin')->user();

        if (! $admin instanceof PlatformAdmin) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Oturum açmanız gerekiyor.'], 401)
                : redirect()->guest(route('admin.login'));
        }

        $denied = match (true) {
            ! $admin->is_active => 'inactive',
            $admin->isLocked() => 'locked',
            ! $admin->hasConfirmedTwoFactor() => 'two_factor_missing',
            ! $admin->allowsIp($request->ip()) => 'ip_not_allowed',
            default => null,
        };

        if ($denied !== null) {
            Auth::guard('admin')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $this->audit->log('auth.admin_session_revoked', $admin, $admin, ['reason' => $denied], Severity::Warning);

            return redirect()->route('admin.login');
        }

        return $next($request);
    }
}
