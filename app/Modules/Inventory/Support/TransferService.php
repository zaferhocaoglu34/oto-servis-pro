<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\DocumentNumbers;
use App\Modules\Inventory\Enums\MovementType;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\StockTransferItem;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Depolar arası transfer (TR2026-0001). Çıkış ve giriş hareketleri tek transaction'da, kaynak deponun
 * maliyetiyle (ürünün ortalama maliyeti) yazılır; ortalama değişmez.
 */
class TransferService
{
    public const SOURCE = 'stock_transfer';

    public function __construct(
        private readonly StockLedger $ledger,
        private readonly DocumentNumbers $numbers,
        private readonly ActivityLogger $activity,
    ) {}

    /** @param  list<array{product_id: mixed, quantity: mixed}>  $items */
    public function create(int $fromId, int $toId, array $items, ?string $note, Employee $actor): StockTransfer
    {
        if ($fromId === $toId) {
            throw new BusinessRuleViolation('Kaynak ve hedef depo aynı olamaz.', 'to_warehouse_id');
        }

        $from = Warehouse::query()->where('is_active', true)->find($fromId) ?? throw new BusinessRuleViolation('Etkin bir kaynak depo seçin.', 'from_warehouse_id');
        $to = Warehouse::query()->where('is_active', true)->find($toId) ?? throw new BusinessRuleViolation('Etkin bir hedef depo seçin.', 'to_warehouse_id');

        $products = Product::query()->with('unit')->whereIn('id', array_map(fn ($i) => (int) $i['product_id'], $items))->get()->keyBy('id');
        $lines = [];

        foreach ($items as $index => $item) {
            $product = $products->get((int) $item['product_id']) ?? throw new BusinessRuleViolation('Satır '.($index + 1).': ürün seçin.', "items.{$index}.product_id");

            if (! $product->is_stock_tracked) {
                throw new BusinessRuleViolation("{$product->name} stok takibinde değil.", "items.{$index}.product_id");
            }

            if (isset($lines[$product->id])) {
                throw new BusinessRuleViolation("{$product->name} iki kez yazılmış; tek satırda toplayın.", "items.{$index}.product_id");
            }

            $lines[$product->id] = Quantity::positive($item['quantity'], $product->unit, "items.{$index}.quantity");
        }

        if ($lines === []) {
            throw new BusinessRuleViolation('En az bir satır ekleyin.', 'items');
        }

        $this->numbers->prepare(self::SOURCE);

        return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($from, $to, $lines, $note, $actor): StockTransfer {
            $transfer = new StockTransfer;
            $transfer->forceFill([
                'transfer_no' => $this->numbers->next(self::SOURCE),
                'from_warehouse_id' => $from->id,
                'to_warehouse_id' => $to->id,
                'note' => ($n = trim((string) $note)) === '' ? null : mb_substr($n, 0, 500),
                'created_by' => $actor->id,
            ])->save();

            $entries = [];
            foreach ($lines as $productId => $quantity) {
                StockTransferItem::query()->create(['stock_transfer_id' => $transfer->id, 'product_id' => $productId, 'quantity' => $quantity]);
                $entries[] = new StockEntry($productId, $from->id, MovementType::TransferOut, '-'.$quantity, null, self::SOURCE, $transfer->id, $transfer->transfer_no.' → '.$to->name);
                $entries[] = new StockEntry($productId, $to->id, MovementType::TransferIn, $quantity, null, self::SOURCE, $transfer->id, $transfer->transfer_no.' ← '.$from->name);
            }

            $this->ledger->post($entries, $actor, null, 'items');
            $this->activity->log('stock.transfer_created', $transfer, null, ['transfer_no' => $transfer->transfer_no, 'from' => $from->id, 'to' => $to->id, 'lines' => count($lines)], $actor);

            return $transfer;
        });
    }
}
