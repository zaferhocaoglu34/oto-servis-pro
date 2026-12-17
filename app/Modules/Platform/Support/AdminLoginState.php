<?php

namespace App\Modules\Platform\Support;

use App\Modules\Platform\Enums\Severity;
use App\Modules\Platform\Models\PlatformAdmin;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Süper admin girişinin iki adımı arasındaki durumu ve hatalı deneme sayacını yönetir.
 * Birinci adımdan sonra oturum açılmaz; yalnızca kısa süreli "bekleyen" kimlik tutulur.
 */
class AdminLoginState
{
    private const PENDING_ID = 'admin_2fa.pending_id';

    private const PENDING_EXPIRES = 'admin_2fa.pending_expires_at';

    public function __construct(
        private readonly Session $session,
        private readonly AuditLogger $audit,
    ) {}

    public function startPending(PlatformAdmin $admin): void
    {
        $this->session->put(self::PENDING_ID, $admin->getKey());
        $this->session->put(
            self::PENDING_EXPIRES,
            now()->addMinutes((int) config('platform.admin_auth.two_factor_pending_minutes', 10))->getTimestamp(),
        );
    }

    public function pendingAdmin(): ?PlatformAdmin
    {
        $id = $this->session->get(self::PENDING_ID);
        $expiresAt = (int) $this->session->get(self::PENDING_EXPIRES, 0);

        if ($id === null || $expiresAt < now()->getTimestamp()) {
            $this->clearPending();

            return null;
        }

        $admin = PlatformAdmin::query()->find($id);

        if ($admin === null || ! $admin->is_active || $admin->isLocked()) {
            $this->clearPending();

            return null;
        }

        return $admin;
    }

    public function clearPending(): void
    {
        $this->session->forget([self::PENDING_ID, self::PENDING_EXPIRES, 'admin_2fa.setup_secret']);
    }

    /**
     * Hatalı şifre veya kod denemesini sayar; sınıra ulaşınca hesabı geçici olarak kilitler.
     */
    public function registerFailure(PlatformAdmin $admin): void
    {
        $max = (int) config('platform.admin_auth.max_attempts', 5);
        $count = $admin->failed_login_count + 1;

        if ($count >= $max) {
            $admin->forceFill([
                'failed_login_count' => 0,
                'locked_until' => now()->addMinutes((int) config('platform.admin_auth.lockout_minutes', 15)),
            ])->save();

            $this->audit->log('auth.admin_locked', $admin, $admin, ['attempts' => $count], Severity::Critical);

            return;
        }

        $admin->forceFill(['failed_login_count' => $count])->save();
    }

    public function completeLogin(PlatformAdmin $admin, Request $request): void
    {
        $this->clearPending();

        Auth::guard('admin')->login($admin);
        $request->session()->regenerate();

        $admin->forceFill([
            'failed_login_count' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        $this->audit->log('auth.admin_login', $admin, $admin);
    }
}
