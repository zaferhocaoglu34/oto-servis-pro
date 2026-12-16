<?php

namespace App\Modules\Platform\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Paketten ayrı satılan ek modül.
 */
class Addon extends MasterModel
{
    protected $table = 'addons';

    protected $fillable = [
        'code',
        'name',
        'feature_id',
        'value',
        'monthly_price',
        'yearly_price',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'monthly_price' => 'decimal:2',
            'yearly_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function feature(): BelongsTo
    {
        return $this->belongsTo(Feature::class);
    }
}
