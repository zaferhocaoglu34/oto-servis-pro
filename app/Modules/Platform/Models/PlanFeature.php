<?php

namespace App\Modules\Platform\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pakette bir özelliğin değeri.
 */
class PlanFeature extends MasterModel
{
    protected $table = 'plan_features';

    protected $fillable = [
        'plan_id',
        'feature_id',
        'value',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    public function feature(): BelongsTo
    {
        return $this->belongsTo(Feature::class);
    }
}
