<?php

namespace App\Modules\Vehicle\Models;

use App\Modules\Customer\Models\Customer;
use App\Modules\Tenancy\Models\TenantModel;
use App\Modules\Vehicle\Enums\FuelType;
use App\Modules\Vehicle\Enums\Transmission;
use App\Modules\Vehicle\Support\PlateNumber;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Araç kartı. Plaka silinmemiş araçlar arasında benzersizdir (active_plate benzersiz indeksi).
 * Kayıtlar yalnızca VehicleService üzerinden değişir.
 */
class Vehicle extends TenantModel
{
    use SoftDeletes;

    protected $table = 'vehicles';

    protected $fillable = [
        'plate',
        'customer_id',
        'brand_id',
        'model_id',
        'model_year',
        'vin',
        'engine_no',
        'fuel_type',
        'transmission',
        'color',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'fuel_type' => FuelType::class,
            'transmission' => Transmission::class,
            'model_year' => 'integer',
            'current_km' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /** @return BelongsTo<VehicleBrand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(VehicleBrand::class, 'brand_id');
    }

    /** @return BelongsTo<VehicleModel, $this> */
    public function vehicleModel(): BelongsTo
    {
        return $this->belongsTo(VehicleModel::class, 'model_id');
    }

    /** @return HasMany<VehicleOwnership, $this> */
    public function ownerships(): HasMany
    {
        return $this->hasMany(VehicleOwnership::class);
    }

    /** @return HasMany<VehicleKmLog, $this> */
    public function kmLogs(): HasMany
    {
        return $this->hasMany(VehicleKmLog::class);
    }

    public function plateForDisplay(): string
    {
        return PlateNumber::format($this->plate);
    }

    public function description(): string
    {
        return trim(implode(' ', array_filter([$this->brand?->name, $this->vehicleModel?->name, $this->model_year])));
    }
}
