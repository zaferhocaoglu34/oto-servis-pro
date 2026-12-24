<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Inventory\Models\ProductStock;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Depolar. Her şubenin bir varsayılan deposu vardır; servis parçası bu depodan düşer. */
class WarehouseService
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function create(int $branchId, string $code, string $name, bool $default, Employee $actor): Warehouse
    {
        $code = mb_strtoupper(trim($code), 'UTF-8');

        return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($branchId, $code, $name, $default, $actor): Warehouse {
            $hasDefault = Warehouse::query()->where('branch_id', $branchId)->where('is_default', true)->lockForUpdate()->exists();

            try {
                $warehouse = Warehouse::query()->create(['branch_id' => $branchId, 'code' => $code, 'name' => trim($name), 'is_default' => false, 'is_active' => true]);
            } catch (UniqueConstraintViolationException) {
                throw new BusinessRuleViolation('Bu depo kodu kullanılıyor.', 'code');
            }

            if ($default || ! $hasDefault) {
                $this->makeDefault($warehouse);
            }

            $this->activity->log('stock.warehouse_created', $warehouse, null, ['code' => $code, 'branch_id' => $branchId], $actor);

            return $warehouse;
        });
    }

    public function update(Warehouse $warehouse, string $name, bool $default, bool $active, Employee $actor): void
    {
        DB::connection(TenantContext::CONNECTION)->transaction(function () use ($warehouse, $name, $default, $active, $actor): void {
            $locked = Warehouse::query()->lockForUpdate()->findOrFail($warehouse->id);

            if (! $active && ($locked->is_default || $default)) {
                throw new BusinessRuleViolation('Şubenin varsayılan deposu pasifleştirilemez; önce başka bir depoyu varsayılan yapın.', 'is_active');
            }

            if (! $active && ProductStock::query()->where('warehouse_id', $locked->id)->where('quantity', '!=', 0)->exists()) {
                throw new BusinessRuleViolation('Stoku olan depo pasifleştirilemez; önce stoku başka depoya aktarın.', 'is_active');
            }

            $old = $locked->only(['name', 'is_default', 'is_active']);
            $locked->forceFill(['name' => trim($name), 'is_active' => $active])->save();

            if ($default && ! $locked->is_default) {
                $this->makeDefault($locked);
            }

            $this->activity->log('stock.warehouse_updated', $locked, $old, $locked->fresh()?->only(['name', 'is_default', 'is_active']), $actor);
        });
    }

    /** Şubenin varsayılan deposu (servis parçası çıkışı için). */
    public static function defaultFor(int $branchId): ?Warehouse
    {
        return Warehouse::query()->where('branch_id', $branchId)->where('is_default', true)->where('is_active', true)->first();
    }

    private function makeDefault(Warehouse $warehouse): void
    {
        Warehouse::query()->where('branch_id', $warehouse->branch_id)->whereKeyNot($warehouse->id)->update(['is_default' => false]);
        $warehouse->forceFill(['is_default' => true])->save();
    }
}
