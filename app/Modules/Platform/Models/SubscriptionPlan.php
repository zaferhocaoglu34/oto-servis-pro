<?php

namespace App\Modules\Platform\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Dinamik abonelik paketi.
 */
class SubscriptionPlan extends MasterModel
{
    protected $table = 'subscription_plans';

    protected $fillable = [
        'code',
        'name',
        'description',
        'monthly_price',
        'yearly_price',
        'currency',
        'trial_days',
        'is_public',
        'custom_for_tenant_id',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'monthly_price' => 'decimal:2',
            'yearly_price' => 'decimal:2',
            'trial_days' => 'integer',
            'is_public' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function features(): HasMany
    {
        return $this->hasMany(PlanFeature::class, 'plan_id');
    }
}
