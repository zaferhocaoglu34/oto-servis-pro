<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\Decimal;
use App\Modules\Inventory\Enums\MovementType;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;

/**
 * Servis modülünün stok kapısı: parça satırı onaylanınca çıkış, onaylı satır veya servis iptal edilince iade.
 * Servis modülü stok tablolarına yazmaz, bu sınıfı çağırır; çağıran servis kaydını zaten kilitlemiştir
 * (kilit sırası: servis → ürün → depo bakiyesi).
 */
class ServiceStock
{
    public const SOURCE = 'service_order_item';

    public function __construct(private readonly StockLedger $ledger) {}

    /**
     * Servis satırında seçilebilecek ürün ve depo doğrulaması. Depo, servisin şubesine ait ve etkin olmalı;
     * boşsa şubenin varsayılan deposu kullanılır.
     *
     * @return array{product: Product, warehouse_id: int|null}
     */
    public function resolveForLine(int $productId, ?int $warehouseId, int $branchId): array
    {
        $product = Product::query()->with('unit')->find($productId) ?? throw new BusinessRuleViolation('Ürün bulunamadı.', 'product_id');

        if (! $product->is_active) {
            throw new BusinessRuleViolation("{$product->name} pasif; başka bir ürün seçin.", 'product_id');
        }

        if (! $product->is_stock_tracked) {
            return ['product' => $product, 'warehouse_id' => null];
        }

        $warehouse = $warehouseId !== null
            ? Warehouse::query()->where('is_active', true)->find($warehouseId)
            : WarehouseService::defaultFor($branchId);

        if ($warehouse === null) {
            throw new BusinessRuleViolation('Bu şubenin etkin bir varsayılan deposu yok; Stok > Depolar ekranından tanımlayın.', 'warehouse_id');
        }

        if ($warehouse->branch_id !== $branchId) {
            throw new BusinessRuleViolation('Servise yalnız kendi şubesinin deposundan parça çıkılabilir.', 'warehouse_id');
        }

        return ['product' => $product, 'warehouse_id' => $warehouse->id];
    }

    /**
     * Onaylanan parça satırları için çıkış hareketi yazar. Eksi stok izni kapalıyken yetersiz stokta
     * hiçbir satır onaylanmaz (InsufficientStock).
     *
     * @param  list<array{id: int, product_id: int, warehouse_id: int|null, quantity: string}>  $lines
     * @return array<int, string> satır id => çıkış birim maliyeti
     */
    public function issue(array $lines, Employee $actor): array
    {
        $entries = [];
        foreach ($lines as $line) {
            if ($line['warehouse_id'] === null) {
                continue;
            }
            $entries[] = new StockEntry($line['product_id'], $line['warehouse_id'], MovementType::ServiceIssue, Decimal::neg($line['quantity'], 3), null, self::SOURCE, $line['id'], 'Servis satırı onayı');
        }

        $costs = [];
        foreach ($this->ledger->post($entries, $actor) as $movement) {
            $costs[(int) $movement->source_id] = (string) $movement->getRawOriginal('unit_cost');
        }

        return $costs;
    }

    /**
     * İptal edilen satırların çıkışlarını, çıkış maliyetiyle iade hareketi olarak geri alır.
     *
     * @param  list<int>  $lineIds
     */
    public function returnLines(array $lineIds, Employee $actor, string $note): int
    {
        if ($lineIds === []) {
            return 0;
        }

        $issues = StockMovement::query()
            ->where('source_type', self::SOURCE)->whereIn('source_id', $lineIds)
            ->where('movement_type', MovementType::ServiceIssue->value)
            ->whereNotIn('id', StockMovement::query()->whereNotNull('reversal_of_id')->select('reversal_of_id'))
            ->orderBy('id')->get();

        $entries = $issues->map(fn (StockMovement $m) => new StockEntry(
            $m->product_id, $m->warehouse_id, MovementType::ServiceReturn,
            Decimal::neg((string) $m->getRawOriginal('quantity'), 3),
            (string) $m->getRawOriginal('unit_cost'), self::SOURCE, (int) $m->source_id, $note, $m->id,
        ))->all();

        return count($this->ledger->post(array_values($entries), $actor, true));
    }

    /** Satır eklerken gösterilen kullanılabilir miktar. */
    public function available(int $productId, ?int $warehouseId): ?string
    {
        return $warehouseId === null ? null : $this->ledger->available($productId, $warehouseId);
    }
}
