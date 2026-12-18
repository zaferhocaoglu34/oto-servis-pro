<?php

namespace App\Modules\Platform\Support;

use App\Modules\Platform\Enums\MembershipStatus;
use App\Modules\Platform\Enums\UserStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Models\UserTenantMembership;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * İşletme üyelikleri (master). Diğer modüller üyelik tablosuna doğrudan yazmaz, bu servisi çağırır.
 */
class MembershipService
{
    public function __construct(private readonly PlanLimits $limits) {}

    /**
     * Kullanıcıyı (yoksa oluşturarak) işletmeye "davet bekliyor" üyeliğiyle ekler. Kullanıcı sınırı
     * kontrol edilir. Üyelik zaten aktifse veya davetliyse olduğu gibi döner.
     */
    public function invite(Tenant $tenant, string $email, string $name, ?int $invitedByUserId): UserTenantMembership
    {
        return DB::connection('master')->transaction(function () use ($tenant, $email, $name, $invitedByUserId): UserTenantMembership {
            // Aynı işletmeye eşzamanlı davetlerde sınır aşılmasın diye işletme satırı kilitlenir.
            Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->first();

            $email = mb_strtolower(trim($email));
            $user = User::query()->where('email', $email)->first();

            $existing = $user === null ? null : UserTenantMembership::query()
                ->where('tenant_id', $tenant->getKey())->where('user_id', $user->id)->first();

            if ($existing !== null && $existing->status !== MembershipStatus::Disabled) {
                return $existing;
            }

            $this->limits->ensureCanAdd($tenant, 'users.max', $this->limits->userCount($tenant));

            $user ??= User::query()->create([
                'name' => $name,
                'email' => $email,
                // Kullanılamaz rastgele parola; gerçek parolayı kişi davet bağlantısıyla belirler.
                'password' => Str::random(64),
                'status' => UserStatus::Active,
            ]);

            if ($existing !== null) {
                $existing->forceFill(['status' => MembershipStatus::Invited, 'invited_by_user_id' => $invitedByUserId, 'accepted_at' => null])->save();

                return $existing;
            }

            return UserTenantMembership::query()->create([
                'user_id' => $user->id,
                'tenant_id' => $tenant->getKey(),
                'is_owner' => false,
                'status' => MembershipStatus::Invited,
                'invited_by_user_id' => $invitedByUserId,
            ]);
        });
    }

    public function membership(Tenant $tenant, int $userId): ?UserTenantMembership
    {
        return UserTenantMembership::query()->where('tenant_id', $tenant->getKey())->where('user_id', $userId)->first();
    }

    /** Üyeliği pasifleştirir; açık oturumlar bir sonraki istekte düşer. Son aktif sahip pasifleştirilemez. */
    public function disable(Tenant $tenant, int $userId): void
    {
        $membership = $this->membership($tenant, $userId) ?? throw new LogicException('Üyelik bulunamadı.');

        if ($membership->is_owner && $this->activeOwnerCount($tenant) <= 1) {
            throw new LogicException('İşletmenin son sahibi pasifleştirilemez.');
        }

        $membership->forceFill([
            'status' => MembershipStatus::Disabled,
            'invitation_token_hash' => null,
            'invitation_expires_at' => null,
        ])->save();
    }

    public function activeOwnerCount(Tenant $tenant): int
    {
        return UserTenantMembership::query()->where('tenant_id', $tenant->getKey())
            ->where('is_owner', true)->where('status', MembershipStatus::Active)->count();
    }

    public function touchAccess(Tenant $tenant, int $userId): void
    {
        UserTenantMembership::query()->where('tenant_id', $tenant->getKey())->where('user_id', $userId)
            ->update(['last_accessed_at' => now()]);
    }
}
