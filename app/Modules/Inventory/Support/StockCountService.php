<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\Decimal;
use App\Modules\Core\Support\DocumentNumbers;
use App\Modules\Inventory\Enums\MovementType;
use App\Modules\Inventory\Enums\StockCountStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductStock;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockCountItem;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Depo sayımı (SY2026-0001). Sayım sürerken servis ve alış durmaz: fark, tamamlama anındaki güncel
 * bakiyeye göre hesaplanıp "sayım farkı" hareketi olarak yazılır. Boş bırakılan satırlar değişmez.
 */
class StockCountService
{
    public const SOURCE = 'stock_count';

    public function __construct(
        private readonly StockLedger $ledger,
        private readonly DocumentNumbers $numbers,
        private readonly ActivityLogger $activity,
    ) {}

    public function start(Warehouse $warehouse, ?string $note, Employee $actor): StockCount
    {
        if (! $warehouse->is_active) {
            throw new BusinessRuleViolation('Pasif depoda sayım başlatılamaz.', 'warehouse_id');
        }

        $this->numbers->prepare(self::SOURCE);

        return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($warehouse, $note, $actor): StockCount {
            Warehouse::query()->lockForUpdate()->findOrFail($warehouse->id);

            if (StockCount::query()->where('warehouse_id', $warehouse->id)->where('status', StockCountStatus::Open->value)->exists()) {
                throw new BusinessRuleViolation('Bu depoda süren bir sayım var.', 'warehouse_id');
            }

            $count = new StockCount;
            $count->forceFill([
                'warehouse_id' => $warehouse->id,
                'count_no' => $this->numbers->next(self::SOURCE),
                'status' => StockCountStatus::Open,
                'started_at' => now(),
                'note' => ($n = trim((string) $note)) === '' ? null : mb_substr($n, 0, 2000),
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ])->save();

            // Depoda bakiyesi olan veya etkin olan takipli ürünler listeye girer (beklenen = başlangıç bakiyesi).
            $balances = ProductStock::query()->where('warehouse_id', $warehouse->id)->pluck('quantity', 'product_id');
            $products = Product::query()->where('is_stock_tracked', true)
                ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $balances->keys()))
                ->orderBy('id')->pluck('id');

            $now = now();
            $rows = $products->map(fn ($id) => [
                'stock_count_id' => $count->id, 'product_id' => $id, 'expected_quantity' => (string) ($balances[$id] ?? '0'),
                'created_at' => $now, 'updated_at' => $now,
            ])->all();

            foreach (array_chunk($rows, 500) as $chunk) {
                StockCountItem::query()->insert($chunk);
            }

            $this->activity->log('stock.count_started', $count, null, ['count_no' => $count->count_no, 'warehouse_id' => $warehouse->id, 'items' => count($rows)], $actor);

            return $count;
        });
    }

    /** @param  array<int|string, mixed>  $counted  ürün id => sayılan miktar (boş: sayılmadı) */
    public function saveCounts(StockCount $count, array $counted, Employee $actor): int
    {
        return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($count, $counted, $actor): int {
            $locked = $this->lockOpen($count);
            $items = StockCountItem::query()->with('product.unit')->where('stock_count_id', $locked->id)->whereIn('product_id', array_map('intval', array_keys($counted)))->get();
            $saved = 0;

            foreach ($items as $item) {
                $raw = $counted[$item->product_id] ?? $counted[(string) $item->product_id] ?? null;
                $value = $raw === null || trim((string) $raw) === '' ? null : Quantity::nonNegative((string) $raw, $item->product?->unit, "counted.{$item->product_id}");

                if ($value !== ($item->counted_quantity === null ? null : (string) $item->getRawOriginal('counted_quantity'))) {
                    $item->forceFill(['counted_quantity' => $value])->save();
                    $saved++;
                }
            }

            $locked->forceFill(['updated_by' => $actor->id])->save();

            return $saved;
        });
    }

    /** @return array{adjusted: int, skipped: int} */
    public function complete(StockCount $count, Employee $actor): array
    {
        return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($count, $actor): array {
            $locked = $this->lockOpen($count);
            $items = StockCountItem::query()->where('stock_count_id', $locked->id)->whereNotNull('counted_quantity')->orderBy('product_id')->get();

            if ($items->isEmpty()) {
                throw new BusinessRuleViolation('Hiç sayım girilmemiş; en az bir ürünün sayılan miktarını yazın.');
            }

            // Sabit kilit sırası: sayım → ürünler (id artan) → bakiyeler. Fark kilit altındaki güncel bakiyeye göre.
            Product::query()->withTrashed()->whereIn('id', $items->pluck('product_id'))->orderBy('id')->lockForUpdate()->get();
            $balances = ProductStock::query()->where('warehouse_id', $locked->warehouse_id)->whereIn('product_id', $items->pluck('product_id'))->pluck('quantity', 'product_id');

            $entries = [];
            foreach ($items as $item) {
                $difference = Decimal::sub((string) $item->getRawOriginal('counted_quantity'), (string) ($balances[$item->product_id] ?? '0'), 3);
                $item->forceFill(['difference' => $difference])->save();

                if (! Decimal::isZero($difference)) {
                    $entries[] = new StockEntry($item->product_id, $locked->warehouse_id, MovementType::CountAdjustment, $difference, null, self::SOURCE, $locked->id, 'Sayım '.$locked->count_no);
                }
            }

            $this->ledger->post($entries, $actor, true);

            $locked->forceFill(['status' => StockCountStatus::Completed, 'completed_at' => now(), 'completed_by' => $actor->id, 'updated_by' => $actor->id])->save();
            $skipped = StockCountItem::query()->where('stock_count_id', $locked->id)->whereNull('counted_quantity')->count();
            $this->activity->log('stock.count_completed', $locked, null, ['count_no' => $locked->count_no, 'adjusted' => count($entries), 'skipped' => $skipped], $actor);

            return ['adjusted' => count($entries), 'skipped' => $skipped];
        });
    }

    public function cancel(StockCount $count, Employee $actor): void
    {
        DB::connection(TenantContext::CONNECTION)->transaction(function () use ($count, $actor): void {
            $locked = $this->lockOpen($count);
            $locked->forceFill(['status' => StockCountStatus::Cancelled, 'updated_by' => $actor->id])->save();
            $this->activity->log('stock.count_cancelled', $locked, null, ['count_no' => $locked->count_no], $actor);
        });
    }

    private function lockOpen(StockCount $count): StockCount
    {
        $locked = StockCount::query()->lockForUpdate()->findOrFail($count->id);

        if ($locked->status !== StockCountStatus::Open) {
            throw new BusinessRuleViolation('Bu sayım kapanmış.');
        }

        return $locked;
    }
}
