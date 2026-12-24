<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\Decimal;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductStock;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Stok defteri: stok miktarını ve ortalama maliyeti değiştiren tek yer.
 *
 * - Çağıran transaction açmış olmalıdır; bir iş olayının bütün hareketleri o transaction'da yazılır.
 * - Kilit sırası: önce ürün satırları (id artan), sonra depo bakiyeleri (ürün, depo artan). Ürün kilidi
 *   aynı ürüne dokunan bütün işlemleri sıraya sokar; bakiye satırı yoksa kilit altında oluşturulur.
 * - Ortalama maliyet ürün bazındadır: açılış, alış ve servis iadesi girişleri yeniden hesaplatır,
 *   diğer hareketler ortalamayı değiştirmez. Toplam miktar sıfır veya eksiyken gelen giriş ortalamayı
 *   kendi birim maliyetine eşitler.
 * - Stok takibi kapalı ürünler hareket yazmaz.
 */
class StockLedger
{
    public function __construct(private readonly TenantSettings $settings) {}

    public function negativeAllowed(): bool
    {
        return $this->settings->bool(TenantSettings::NEGATIVE_STOCK_ALLOWED);
    }

    /**
     * @param  list<StockEntry>  $entries
     * @return list<StockMovement>
     */
    public function post(array $entries, ?Employee $actor, ?bool $allowNegative = null, string $errorField = 'form'): array
    {
        if ($entries === []) {
            return [];
        }

        if (DB::connection(TenantContext::CONNECTION)->transactionLevel() === 0) {
            throw new LogicException('Stok hareketi transaction içinde yazılmalıdır.');
        }

        $allowNegative ??= $this->negativeAllowed();

        $productIds = array_values(array_unique(array_map(fn (StockEntry $e) => $e->productId, $entries)));
        sort($productIds);

        /** @var Collection<int, Product> $products */
        $products = Product::query()->withTrashed()->whereIn('id', $productIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        $entries = array_values(array_filter($entries, function (StockEntry $e) use ($products): bool {
            $product = $products->get($e->productId) ?? throw new LogicException("Ürün bulunamadı: {$e->productId}");

            return $product->is_stock_tracked && ! Decimal::isZero($e->quantity);
        }));

        if ($entries === []) {
            return [];
        }

        $pairs = [];
        foreach ($entries as $e) {
            $pairs[$e->productId.'-'.$e->warehouseId] = [$e->productId, $e->warehouseId];
        }
        uasort($pairs, fn (array $a, array $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        $now = now();
        ProductStock::query()->insertOrIgnore(array_map(fn (array $p) => [
            'product_id' => $p[0], 'warehouse_id' => $p[1], 'quantity' => '0', 'reserved_quantity' => '0', 'lock_version' => 0, 'updated_at' => $now,
        ], array_values($pairs)));

        $stocks = [];
        foreach ($pairs as $key => [$productId, $warehouseId]) {
            $stocks[$key] = ProductStock::query()->where('product_id', $productId)->where('warehouse_id', $warehouseId)->lockForUpdate()->firstOrFail();
        }

        $totals = ProductStock::query()->whereIn('product_id', $productIds)
            ->selectRaw('product_id, SUM(quantity) AS total')->groupBy('product_id')->pluck('total', 'product_id');

        $quantities = [];
        foreach ($stocks as $key => $stock) {
            $quantities[$key] = (string) $stock->getRawOriginal('quantity');
        }
        $averages = [];
        $productTotals = [];
        foreach ($products as $product) {
            $averages[$product->id] = (string) $product->getRawOriginal('average_cost');
            $productTotals[$product->id] = (string) ($totals[$product->id] ?? '0');
        }

        $shortages = [];
        $movements = [];

        foreach ($entries as $e) {
            $key = $e->productId.'-'.$e->warehouseId;
            $before = $quantities[$key];
            $after = Decimal::add($before, $e->quantity, 3);
            $productTotalBefore = $productTotals[$e->productId];
            $average = $averages[$e->productId];
            $unitCost = $e->unitCost !== null ? Decimal::round($e->unitCost, 4) : $average;

            if (Decimal::isNegative($e->quantity) && Decimal::isNegative($after) && ! $allowNegative) {
                $shortages[$key] = [$e->productId, $e->warehouseId, $before, Decimal::add($shortages[$key][3] ?? '0', Decimal::neg($e->quantity, 3), 3)];
            }

            if ($e->type->recalculatesAverage() && ! Decimal::isNegative($e->quantity)) {
                $average = Decimal::cmp($productTotalBefore, '0') <= 0
                    ? $unitCost
                    : Decimal::div(
                        Decimal::add(Decimal::mul($productTotalBefore, $average, 10), Decimal::mul($e->quantity, $unitCost, 10), 10),
                        Decimal::add($productTotalBefore, $e->quantity, 3),
                        4,
                    );
            }

            $quantities[$key] = $after;
            $productTotals[$e->productId] = Decimal::add($productTotalBefore, $e->quantity, 3);
            $averages[$e->productId] = $average;

            $movements[] = [
                'product_id' => $e->productId,
                'warehouse_id' => $e->warehouseId,
                'movement_type' => $e->type->value,
                'quantity' => Decimal::round($e->quantity, 3),
                'unit_cost' => $unitCost,
                'total_cost' => Decimal::round(Decimal::mul($e->quantity, $unitCost, 10), 2),
                'balance_after' => $after,
                'average_cost_after' => $average,
                'source_type' => $e->sourceType,
                'source_id' => $e->sourceId,
                'reversal_of_id' => $e->reversalOfId,
                'note' => $e->note === null ? null : mb_substr($e->note, 0, 255),
                'created_by' => $actor?->id,
                'created_at' => $now,
            ];
        }

        if ($shortages !== []) {
            throw new InsufficientStock($this->describeShortages(array_values($shortages), $products), $errorField);
        }

        $written = [];
        foreach ($movements as $row) {
            $written[] = StockMovement::query()->create($row);
        }

        foreach ($stocks as $key => $stock) {
            ProductStock::query()->whereKey($stock->id)->update([
                'quantity' => $quantities[$key],
                'lock_version' => DB::raw('lock_version + 1'),
                'updated_at' => $now,
            ]);
        }

        foreach ($products as $product) {
            if ($averages[$product->id] !== (string) $product->getRawOriginal('average_cost')) {
                Product::query()->withTrashed()->whereKey($product->id)->update(['average_cost' => $averages[$product->id]]);
            }
        }

        return $written;
    }

    /**
     * Bir depodaki kullanılabilir miktar (kilitlemeden, gösterim için).
     */
    public function available(int $productId, int $warehouseId): string
    {
        $value = ProductStock::query()->where('product_id', $productId)->where('warehouse_id', $warehouseId)->value('quantity');

        return $value === null ? '0.000' : (string) $value;
    }

    /**
     * @param  list<array{0: int, 1: int, 2: string, 3: string}>  $shortages
     * @param  Collection<int, Product>  $products
     * @return list<string>
     */
    private function describeShortages(array $shortages, $products): array
    {
        $warehouses = Warehouse::query()->whereIn('id', array_column($shortages, 1))->pluck('name', 'id');
        $lines = [];

        foreach ($shortages as [$productId, $warehouseId, $before, $needed]) {
            /** @var Product $product */
            $product = $products->get($productId);
            $product->loadMissing('unit');
            $unit = $product->unit->name;
            $available = Decimal::cmp($before, '0') < 0 ? '0' : $before;
            $missing = Decimal::sub($needed, $available, 3);
            $lines[] = sprintf(
                '%s (%s) için %s deposunda %s %s var, %s %s gerekiyor, %s %s eksik',
                $product->name, $product->sku, $warehouses[$warehouseId] ?? '?',
                Decimal::forDisplay($available), $unit, Decimal::forDisplay($needed), $unit, Decimal::forDisplay($missing), $unit,
            );
        }

        return $lines;
    }
}
