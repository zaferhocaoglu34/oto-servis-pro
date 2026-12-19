<?php

namespace App\Modules\Panel\Support;

use App\Modules\Platform\Enums\Severity;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\AuditLogger;
use Illuminate\Contracts\Session\Session;

/**
 * İşletme paneli girişinde iki adım arasındaki durum ve hatalı deneme sayacı.
 * Bekleyen kimlik işletmeye bağlıdır; başka işletmenin adresinde geçmez.
 */
class PanelLoginState
{
    private const PENDING = 'panel_2fa.pending';

    public function __construct(
        private readonly Session $session,
        private readonly AuditLogger $audit,
    ) {}

    public function startPending(User $user, Tenant $tenant, bool $remember): void
    {
        $this->session->put(self::PENDING, [
            'user_id' => $user->getKey(),
            'tenant_uuid' => $tenant->uuid,
            'remember' => $remember,
            'expires_at' => now()->addMinutes(10)->getTimestamp(),
        ]);
    }

    /** @return array{user: User, remember: bool}|null */
    public function pending(Tenant $tenant): ?array
    {
        $data = $this->session->get(self::PENDING);

        if (! is_array($data) || ($data['tenant_uuid'] ?? null) !== $tenant->uuid || ($data['expires_at'] ?? 0) < now()->getTimestamp()) {
            $this->clearPending();

            return null;
        }

        $user = User::query()->find($data['user_id']);

        if ($user === null || $this->isLocked($user)) {
            $this->clearPending();

            return null;
        }

        return ['user' => $user, 'remember' => (bool) $data['remember']];
    }

    public function clearPending(): void
    {
        $this->session->forget(self::PENDING);
    }

    public function isLocked(User $user): bool
    {
        return $user->locked_until !== null && $user->locked_until->isFuture();
    }

    /** Hatalı parola/kod denemesini sayar; sınırda hesabı geçici kilitler (master'a uyarı yazılır). */
    public function registerFailure(User $user, Tenant $tenant): bool
    {
        $max = (int) config('platform.panel_auth.max_attempts', 5);
        $count = $user->failed_login_count + 1;

        if ($count >= $max) {
            $user->forceFill([
                'failed_login_count' => 0,
                'locked_until' => now()->addMinutes((int) config('platform.panel_auth.lockout_minutes', 15)),
            ])->save();

            $this->audit->log('auth.user_locked', $user, $user, ['attempts' => $count], Severity::Warning, $tenant->id);

            return true;
        }

        $user->forceFill(['failed_login_count' => $count])->save();

        return false;
    }
}
