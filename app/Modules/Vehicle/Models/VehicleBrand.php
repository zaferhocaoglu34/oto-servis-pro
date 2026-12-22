<?php

namespace App\Modules\Vehicle\Models;

use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Araç markası. Platform listesi kurulumda kopyalanır (source=platform); işletme kendi markasını ekleyebilir.
 */
class VehicleBrand extends TenantModel
{
    public const SOURCE_PLATFORM = 'platform';

    public const SOURCE_TENANT = 'tenant';

    protected $table = 'vehicle_brands';

    protected $fillable = ['name', 'source', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasMany<VehicleModel, $this> */
    public function models(): HasMany
    {
        return $this->hasMany(VehicleModel::class, 'brand_id');
    }
}
