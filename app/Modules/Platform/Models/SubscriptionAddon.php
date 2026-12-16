<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Enums\AddonStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aboneliğe eklenmiş ek modül.
 */
class SubscriptionAddon extends MasterModel
{
    protected $table = 'subscription_addons';

    protected $fillable = [
        'subscription_id',
        'addon_id',
        'quantity',
        'unit_price',
        'status',
        'starts_at',
        'ends_at',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'status' => AddonStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'quantity' => 'integer',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function addon(): BelongsTo
    {
        return $this->belongsTo(Addon::class);
    }
}
