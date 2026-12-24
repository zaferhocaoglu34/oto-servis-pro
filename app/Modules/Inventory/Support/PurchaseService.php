<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Accounting\Support\SupplierPostings;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\Decimal;
use App\Modules\Inventory\Enums\MovementType;
use App\Modules\Inventory\Enums\PurchaseStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\PurchaseInvoice;
use App\Modules\Inventory\Models\PurchaseInvoiceItem;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Alış faturası. Taslak serbestçe düzenlenir; kesinleşince her satır alış hareketi olarak stoka girer ve
 * ortalama maliyeti günceller. Kesinleşmiş fatura değiştirilmez, iptal edilir: alış hareketleri ters kayıtla
 * (aynı birim maliyetle) çıkarılır. Birim maliyet = indirim sonrası KDV hariç satır tutarı / miktar.
 * Kesinleşen fatura tedarikçi carisine borç yazar, iptalde borç ters kayıtla geri alınır (Aşama 8).
 */
class PurchaseService
{
    public const SOURCE = 'purchase_invoice';

    public function __construct(
        private readonly StockLedger $ledger,
        private readonly ActivityLogger $activity,
        private readonly SupplierPostings $postings,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $items
     */
    public function createDraft(array $data, array $items, Employee $actor): PurchaseInvoice
    {
        $header = $this->header($data);
        $lines = $this->lines($items);

        return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($header, $lines, $actor): PurchaseInvoice {
            $invoice = new PurchaseInvoice;
            $invoice->forceFill($header + ['status' => PurchaseStatus::Draft, 'created_by' => $actor->id, 'updated_by' => $actor->id]);
            $this->saveUnique($invoice);
            $this->replaceItems($invoice, $lines);
            $this->activity->log('stock.purchase_created', $invoice, null, ['invoice_no' => $invoice->invoice_no, 'supplier_id' => $invoice->supplier_id], $actor);

            return $invoice;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $items
     */
    public function updateDraft(PurchaseInvoice $invoice, array $data, array $items, Employee $actor): void
    {
        $header = $this->header($data);
        $lines = $this->lines($items);

        DB::connection(TenantContext::CONNECTION)->transaction(function () use ($invoice, $header, $lines, $actor): void {
            $locked = $this->lockDraft($invoice);
            $locked->forceFill($header + ['updated_by' => $actor->id]);
            $this->saveUnique($locked);
            PurchaseInvoiceItem::query()->where('purchase_invoice_id', $locked->id)->delete();
            $this->replaceItems($locked, $lines);
            $this->activity->log('stock.purchase_updated', $locked, null, ['invoice_no' => $locked->invoice_no], $actor);
        });
    }

    /** Taslağı kesinleştirir: satırlar stoka girer. */
    public function post(PurchaseInvoice $invoice, Employee $actor): void
    {
        DB::connection(TenantContext::CONNECTION)->transaction(function () use ($invoice, $actor): void {
            $locked = $this->lockDraft($invoice);
            $items = PurchaseInvoiceItem::query()->where('purchase_invoice_id', $locked->id)->orderBy('sort_order')->get();

            if ($items->isEmpty()) {
                throw new BusinessRuleViolation('Kesinleştirmek için en az bir satır ekleyin.');
            }

            if (! Warehouse::query()->whereKey($locked->warehouse_id)->where('is_active', true)->exists()) {
                throw new BusinessRuleViolation('Faturanın deposu pasif; taslakta başka bir depo seçin.', 'warehouse_id');
            }

            $entries = $items->map(fn (PurchaseInvoiceItem $item) => new StockEntry(
                $item->product_id,
                $locked->warehouse_id,
                MovementType::Purchase,
                (string) $item->getRawOriginal('quantity'),
                Decimal::div((string) $item->getRawOriginal('line_subtotal'), (string) $item->getRawOriginal('quantity'), 4),
                self::SOURCE,
                $locked->id,
                'Alış '.$locked->invoice_no,
            ))->all();

            $this->ledger->post(array_values($entries), $actor, true);
            $this->postings->record($locked, $actor);

            $locked->forceFill(['status' => PurchaseStatus::Posted, 'posted_at' => now(), 'posted_by' => $actor->id, 'updated_by' => $actor->id])->save();
            $this->activity->log('stock.purchase_posted', $locked, null, ['invoice_no' => $locked->invoice_no, 'grand_total' => (string) $locked->grand_total], $actor);
        });
    }

    /** Taslak iptal edilir; kesinleşmiş fatura ters kayıtla iptal edilir. */
    public function cancel(PurchaseInvoice $invoice, string $reason, Employee $actor): void
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new BusinessRuleViolation('İptal gerekçesi yazın.', 'reason');
        }

        DB::connection(TenantContext::CONNECTION)->transaction(function () use ($invoice, $reason, $actor): void {
            $locked = PurchaseInvoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($locked->status === PurchaseStatus::Cancelled) {
                throw new BusinessRuleViolation('Fatura zaten iptal edilmiş.');
            }

            $wasPosted = $locked->status === PurchaseStatus::Posted;

            if ($wasPosted) {
                $movements = StockMovement::query()
                    ->where('source_type', self::SOURCE)->where('source_id', $locked->id)
                    ->where('movement_type', MovementType::Purchase->value)
                    ->whereNotIn('id', StockMovement::query()->whereNotNull('reversal_of_id')->select('reversal_of_id'))
                    ->orderBy('id')->get();

                $entries = $movements->map(fn (StockMovement $m) => new StockEntry(
                    $m->product_id,
                    $m->warehouse_id,
                    MovementType::PurchaseReversal,
                    Decimal::neg((string) $m->getRawOriginal('quantity'), 3),
                    (string) $m->getRawOriginal('unit_cost'),
                    self::SOURCE,
                    $locked->id,
                    'Alış iptali '.$locked->invoice_no,
                    $m->id,
                ))->all();

                $this->ledger->post(array_values($entries), $actor);
                $this->postings->reverse($locked, $actor);
            }

            $note = trim((string) $locked->note);
            $locked->forceFill([
                'status' => PurchaseStatus::Cancelled,
                'note' => mb_substr(($note === '' ? '' : $note."\n").'İptal: '.$reason, 0, 2000),
                'updated_by' => $actor->id,
            ])->save();

            $this->activity->log('stock.purchase_cancelled', $locked, ['status' => $wasPosted ? 'posted' : 'draft'], ['status' => 'cancelled', 'reason' => mb_substr($reason, 0, 255)], $actor);
        });
    }

    private function lockDraft(PurchaseInvoice $invoice): PurchaseInvoice
    {
        $locked = PurchaseInvoice::query()->lockForUpdate()->findOrFail($invoice->id);

        if ($locked->status !== PurchaseStatus::Draft) {
            throw new BusinessRuleViolation('Yalnız taslak fatura değiştirilebilir veya kesinleştirilebilir.');
        }

        return $locked;
    }

    private function saveUnique(PurchaseInvoice $invoice): void
    {
        $duplicate = PurchaseInvoice::query()->where('supplier_id', $invoice->supplier_id)->where('invoice_no', $invoice->invoice_no)
            ->when($invoice->exists, fn ($q) => $q->whereKeyNot($invoice->id))->exists();

        if ($duplicate) {
            throw new BusinessRuleViolation('Bu tedarikçinin bu numaralı faturası zaten kayıtlı.', 'invoice_no');
        }

        try {
            $invoice->save();
        } catch (UniqueConstraintViolationException) {
            throw new BusinessRuleViolation('Bu tedarikçinin bu numaralı faturası zaten kayıtlı.', 'invoice_no');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function header(array $data): array
    {
        $supplier = Supplier::query()->findOrFail((int) $data['supplier_id']);
        $warehouse = Warehouse::query()->where('is_active', true)->find((int) $data['warehouse_id'])
            ?? throw new BusinessRuleViolation('Etkin bir depo seçin.', 'warehouse_id');
        $note = trim((string) ($data['note'] ?? ''));

        return [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'branch_id' => $warehouse->branch_id,
            'invoice_no' => mb_strtoupper(trim((string) $data['invoice_no']), 'UTF-8'),
            'invoice_date' => $data['invoice_date'],
            'due_date' => ($data['due_date'] ?? null) ?: null,
            'note' => $note === '' ? null : mb_substr($note, 0, 2000),
        ];
    }

    /**
     * Satırları doğrular ve tutarları hesaplar. Tutarlar kuruşa yuvarlanır (yarımda yukarı).
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function lines(array $items): array
    {
        $products = Product::query()->with('unit')->whereIn('id', array_map(fn ($i) => (int) ($i['product_id'] ?? 0), $items))->get()->keyBy('id');
        $lines = [];

        foreach ($items as $index => $item) {
            $product = $products->get((int) ($item['product_id'] ?? 0)) ?? throw new BusinessRuleViolation('Satır '.($index + 1).': ürün seçin.', "items.{$index}.product_id");

            if (! $product->is_active) {
                throw new BusinessRuleViolation('Satır '.($index + 1).": {$product->name} pasif.", "items.{$index}.product_id");
            }

            $quantity = Quantity::positive($item['quantity'] ?? '', $product->unit, "items.{$index}.quantity");
            $unitPrice = Quantity::money($item['unit_price'] ?? '', "items.{$index}.unit_price", 4);
            $discount = Quantity::money(($item['discount_amount'] ?? '') === '' ? '0' : $item['discount_amount'], "items.{$index}.discount_amount");
            $vatRate = Quantity::money(($item['vat_rate'] ?? '') === '' ? (string) $product->getRawOriginal('vat_rate') : $item['vat_rate'], "items.{$index}.vat_rate");

            if (Decimal::cmp($vatRate, '100') > 0) {
                throw new BusinessRuleViolation('KDV oranı 100\'den büyük olamaz.', "items.{$index}.vat_rate");
            }

            $gross = Decimal::round(Decimal::mul($quantity, $unitPrice, 10), 2);
            $subtotal = Decimal::sub($gross, $discount, 2);

            if (Decimal::isNegative($subtotal)) {
                throw new BusinessRuleViolation('İndirim satır tutarından büyük olamaz.', "items.{$index}.discount_amount");
            }

            $vat = Decimal::round(Decimal::div(Decimal::mul($subtotal, $vatRate, 10), '100', 10), 2);

            $lines[] = [
                'product_id' => $product->id,
                'description' => mb_substr(trim((string) ($item['description'] ?? '')) ?: $product->name, 0, 255),
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount_amount' => $discount,
                'vat_rate' => $vatRate,
                'line_subtotal' => $subtotal,
                'line_vat' => $vat,
                'line_total' => Decimal::add($subtotal, $vat, 2),
                'gross' => $gross,
            ];
        }

        if ($lines === []) {
            throw new BusinessRuleViolation('En az bir satır ekleyin.', 'items');
        }

        return $lines;
    }

    /** @param  list<array<string, mixed>>  $lines */
    private function replaceItems(PurchaseInvoice $invoice, array $lines): void
    {
        $totals = ['subtotal' => '0', 'discount_total' => '0', 'vat_total' => '0', 'grand_total' => '0'];

        foreach ($lines as $sort => $line) {
            $totals['subtotal'] = Decimal::add($totals['subtotal'], $line['gross'], 2);
            $totals['discount_total'] = Decimal::add($totals['discount_total'], $line['discount_amount'], 2);
            $totals['vat_total'] = Decimal::add($totals['vat_total'], $line['line_vat'], 2);
            $totals['grand_total'] = Decimal::add($totals['grand_total'], $line['line_total'], 2);
            unset($line['gross']);
            PurchaseInvoiceItem::query()->create($line + ['purchase_invoice_id' => $invoice->id, 'sort_order' => $sort + 1]);
        }

        $invoice->forceFill($totals)->save();
    }
}
