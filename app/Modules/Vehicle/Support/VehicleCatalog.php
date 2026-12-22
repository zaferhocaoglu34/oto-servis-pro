<?php

namespace App\Modules\Vehicle\Support;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Vehicle\Models\VehicleBrand;
use App\Modules\Vehicle\Models\VehicleModel;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Marka ve model tanımları. Platform yalnız markaları verir; modeller işletmede ilk kullanımda eklenir.
 */
class VehicleCatalog
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function addBrand(string $name, ?Employee $actor = null): VehicleBrand
    {
        $name = $this->clean($name);

        if (VehicleBrand::query()->where('name', $name)->exists()) {
            throw new BusinessRuleViolation('Bu marka zaten listede.', 'name');
        }

        $brand = VehicleBrand::query()->create(['name' => $name, 'source' => VehicleBrand::SOURCE_TENANT, 'is_active' => true]);
        $this->activity->log('vehicle_brand.created', $brand, null, ['name' => $name], $actor);

        return $brand;
    }

    public function setBrandActive(VehicleBrand $brand, bool $active, ?Employee $actor = null): void
    {
        $brand->forceFill(['is_active' => $active])->save();
        $this->activity->log('vehicle_brand.updated', $brand, null, ['is_active' => $active], $actor);
    }

    public function setModelActive(VehicleModel $model, bool $active, ?Employee $actor = null): void
    {
        $model->forceFill(['is_active' => $active])->save();
        $this->activity->log('vehicle_model.updated', $model, null, ['is_active' => $active], $actor);
    }

    /**
     * Formda yazılan modeli bulur; yoksa markanın altına ekler. Aynı anda iki kayıt aynı modeli
     * eklemeye çalışırsa benzersiz indeks ikincisini mevcut kayda yönlendirir.
     */
    public function resolveModel(int $brandId, ?string $name, ?Employee $actor = null): ?VehicleModel
    {
        $name = $this->clean((string) $name);

        if ($name === '') {
            return null;
        }

        $existing = VehicleModel::query()->where('brand_id', $brandId)->where('name', $name)->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            $model = VehicleModel::query()->create(['brand_id' => $brandId, 'name' => $name, 'source' => VehicleBrand::SOURCE_TENANT, 'is_active' => true]);
        } catch (UniqueConstraintViolationException) {
            return VehicleModel::query()->where('brand_id', $brandId)->where('name', $name)->firstOrFail();
        }

        $this->activity->log('vehicle_model.created', $model, null, ['brand_id' => $brandId, 'name' => $name], $actor);

        return $model;
    }

    private function clean(string $name): string
    {
        return trim(preg_replace('/\s+/u', ' ', $name) ?? '');
    }
}
