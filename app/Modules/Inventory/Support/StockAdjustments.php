<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\Decimal;
use App\Modules\Inventory\Enums\MovementType;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** Elle stok düzeltmesi (stok.sayim): gerekçe zorunlu, güncel ortalama maliyetle yazılır. */
class StockAdjustments
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly ActivityLogger $activity,
    ) {}

    public function adjust(Product $product, int $warehouseId, string $direction, mixed $quantity, string $reason, Employee $actor): StockMovement
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new BusinessRuleViolation('Düzeltme gerekçesi yazın.', 'reason');
        }

        if (! $product->is_stock_tracked) {
            throw new BusinessRuleViolation('Bu ürün stok takibinde değil.');
        }

        $warehouse = Warehouse::query()->where('is_active', true)->find($warehouseId) ?? throw new BusinessRuleViolation('Etkin bir depo seçin.', 'warehouse_id');
        $qty = Quantity::positive($quantity, $product->unit, 'quantity');
        $signed = $direction === 'out' ? Decimal::neg($qty, 3) : $qty;

        return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($product, $warehouse, $signed, $reason, $actor): StockMovement {
            [$movement] = $this->ledger->post([new StockEntry($product->id, $warehouse->id, MovementType::ManualAdjustment, $signed, null, 'manual', null, mb_substr($reason, 0, 255))], $actor, null, 'quantity');
            $this->activity->log('stock.manual_adjustment', $product, null, ['warehouse_id' => $warehouse->id, 'quantity' => $signed, 'reason' => mb_substr($reason, 0, 255)], $actor);

            return $movement;
        });
    }
}
