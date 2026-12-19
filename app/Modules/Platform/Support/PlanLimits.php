<?php

namespace App\Modules\Platform\Support;

use App\Modules\Platform\Enums\MembershipStatus;
use App\Modules\Platform\Exceptions\PlanLimitReached;
use App\Modules\Platform\Models\PlanFeature;
use App\Modules\Platform\Models\Subscription;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Models\UserTenantMembership;

/**
 * Paket limiti iskeleti (Aşama 4). İşletmenin canlı aboneliğindeki paketin sayısal sınırlarını
 * okur. Ek modüllerin sınırı artırması ve ödeme durumuna göre kısıtlama Aşama 11'de eklenir.
 *
 * Sınır tanımlı değilse veya canlı abonelik yoksa sınırsız sayılmaz: canlı abonelik yoksa 0 döner.
 */
class PlanLimits
{
    /** Sınırın değeri; null = sınırsız (paket özelliği tanımlı değil veya "unlimited"). */
    public function limit(Tenant $tenant, string $featureKey): ?int
    {
        $subscription = Subscription::query()
            ->where('tenant_id', $tenant->getKey())
            ->orderByDesc('id')
            ->get()
            ->first(fn (Subscription $s) => $s->status->isLive());

        if ($subscription === null) {
            return 0;
        }

        $value = PlanFeature::query()
            ->where('plan_id', $subscription->plan_id)
            ->whereHas('feature', fn ($q) => $q->where('key', $featureKey))
            ->value('value');

        // Tanımsız veya "unlimited" = sınırsız.
        return $value === null || ! ctype_digit((string) $value) ? null : (int) $value;
    }

    /**
     * Mevcut sayı sınıra ulaştıysa PlanLimitReached atar.
     *
     * @throws PlanLimitReached
     */
    public function ensureCanAdd(Tenant $tenant, string $featureKey, int $currentCount): void
    {
        $limit = $this->limit($tenant, $featureKey);

        if ($limit !== null && $currentCount >= $limit) {
            throw PlanLimitReached::for($featureKey, $limit);
        }
    }

    /** Kullanıcı sınırına sayılan üyelikler: aktif ve davet bekleyenler. */
    public function userCount(Tenant $tenant): int
    {
        return UserTenantMembership::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereIn('status', [MembershipStatus::Active, MembershipStatus::Invited])
            ->count();
    }
}
