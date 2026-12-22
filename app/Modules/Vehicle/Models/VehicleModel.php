<?php

namespace App\Modules\Vehicle\Models;

use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Araç modeli; işletmede ilk kullanımda eklenir.
 */
class VehicleModel extends TenantModel
{
    protected $table = 'vehicle_models';

    protected $fillable = ['brand_id', 'name', 'source', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<VehicleBrand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(VehicleBrand::class, 'brand_id');
    }
}
