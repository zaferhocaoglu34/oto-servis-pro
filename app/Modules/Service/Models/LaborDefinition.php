<?php

namespace App\Modules\Service\Models;

use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** İşçilik tanımı. Fiyat ve KDV alanları Aşama 8'de ekrana gelir; bu aşamada fiyat 0, KDV varsayılan oran. */
class LaborDefinition extends TenantModel
{
    use SoftDeletes;

    protected $table = 'labor_definitions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'standard_hours' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'vat_rate' => 'decimal:2',
            'price_includes_vat' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<LaborCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(LaborCategory::class, 'category_id');
    }
}
