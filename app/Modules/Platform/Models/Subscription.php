<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Enums\BillingCycle;
use App\Modules\Platform\Enums\SubscriptionStatus;
use App\Modules\Platform\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * İşletme aboneliği. Geçmiş abonelikler silinmez.
 */
class Subscription extends MasterModel
{
    use HasPublicUuid;

    protected $table = 'subscriptions';

    protected $fillable = [
        'tenant_id',
        'plan_id',
        'billing_cycle',
        'status',
        'price',
        'currency',
        'trial_ends_at',
        'current_period_start',
        'current_period_end',
        'grace_ends_at',
        'cancel_at_period_end',
        'cancelled_at',
        'cancellation_reason',
        'provider',
        'provider_subscription_ref',
    ];

    protected function casts(): array
    {
        return [
            'billing_cycle' => BillingCycle::class,
            'status' => SubscriptionStatus::class,
            'price' => 'decimal:2',
            'trial_ends_at' => 'datetime',
            'current_period_start' => 'datetime',
            'current_period_end' => 'datetime',
            'grace_ends_at' => 'datetime',
            'cancel_at_period_end' => 'boolean',
            'cancelled_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    public function addons(): HasMany
    {
        return $this->hasMany(SubscriptionAddon::class);
    }
}
