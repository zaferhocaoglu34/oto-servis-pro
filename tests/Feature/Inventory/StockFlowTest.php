<?php

namespace Tests\Feature\Inventory;

use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Inventory\Enums\MovementType;
use App\Modules\Inventory\Enums\PurchaseStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductStock;
use App\Modules\Inventory\Models\PurchaseInvoice;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Platform\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/**
 * Ürün kartı, açılış stoku, alış faturası (ağırlıklı ortalama maliyet), alış iptali, transfer, sayım ve elle
 * düzeltme. Her adımda depo bakiyesi hareket defterinin toplamına eşittir.
 */
class StockFlowTest extends TestCase
{
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->provisionTenant('stokoto');
        $this->panelLogin($this->tenant, $this->ownerOf($this->tenant)->email, self::OWNER_PASSWORD);
    }

    public function test_product_with_opening_stock_and_purchase_updates_weighted_average_cost(): void
    {
        $product = $this->createProduct('bf-0001', opening: ['10', '100']);

        $this->assertSame('BF-0001', $product->sku);
        $this->assertSame(['10.000', '100.0000'], $this->state($product));

        // 10 adet x 130 TL, 100 TL indirim → KDV hariç 1.200 TL → birim maliyet 120; ortalama (10x100 + 1200) / 20 = 110
        $invoice = $this->createPurchase([['product_id' => $product->id, 'quantity' => '10', 'unit_price' => '130', 'discount_amount' => '100', 'vat_rate' => '20']], 'A-1');
        $this->assertSame(PurchaseStatus::Draft, $invoice->status);
        $this->assertSame(['1300.00', '100.00', '240.00', '1440.00'], [(string) $invoice->subtotal, (string) $invoice->discount_total, (string) $invoice->vat_total, (string) $invoice->grand_total]);
        $this->assertSame(['10.000', '100.0000'], $this->state($product), 'Taslak stoka girmez.');

        $this->post($this->panelUrl($this->tenant, "stok/alislar/{$invoice->uuid}/kesinlestir"))->assertSessionHasNoErrors();
        $this->assertSame(['20.000', '110.0000'], $this->state($product));

        // 3 adet x 33,3333 TL: birim maliyet 4 ondalıkla; ortalama (20x110 + 100) / 23 = 100,0000
        $second = $this->createPurchase([['product_id' => $product->id, 'quantity' => '3', 'unit_price' => '33,3333', 'vat_rate' => '20']], 'A-2');
        $this->post($this->panelUrl($this->tenant, "stok/alislar/{$second->uuid}/kesinlestir"))->assertSessionHasNoErrors();
        $this->assertSame(['23.000', '100.0000'], $this->state($product));

        // Kesinleşmiş fatura düzenlenemez; iptal ters kayıtla, alış maliyetinden çıkar ve ortalamayı değiştirmez.
        $this->put($this->panelUrl($this->tenant, "stok/alislar/{$second->uuid}"), $this->purchasePayload([['product_id' => $product->id, 'quantity' => '1', 'unit_price' => '1']], 'A-2'))
            ->assertSessionHasErrors('form');
        $this->post($this->panelUrl($this->tenant, "stok/alislar/{$second->uuid}/iptal"), [])->assertSessionHasErrors('reason');
        $this->post($this->panelUrl($this->tenant, "stok/alislar/{$second->uuid}/iptal"), ['reason' => 'Yanlış fatura'])->assertSessionHasNoErrors();
        $this->assertSame(['20.000', '100.0000'], $this->state($product));

        [$reversal, $status] = $this->inTenant($this->tenant, fn () => [
            StockMovement::query()->where('movement_type', MovementType::PurchaseReversal->value)->sole(),
            PurchaseInvoice::query()->findOrFail($second->id)->status,
        ]);
        $this->assertSame('-3.000', (string) $reversal->quantity);
        $this->assertSame('33.3333', (string) $reversal->getRawOriginal('unit_cost'));
        $this->assertNotNull($reversal->reversal_of_id);
        $this->assertSame(PurchaseStatus::Cancelled, $status);
        $this->post($this->panelUrl($this->tenant, "stok/alislar/{$second->uuid}/iptal"), ['reason' => 'Tekrar'])->assertSessionHasErrors('form');

        // Aynı tedarikçinin aynı fatura numarası ikinci kez girilemez.
        $this->post($this->panelUrl($this->tenant, 'stok/alislar'), $this->purchasePayload([['product_id' => $product->id, 'quantity' => '1', 'unit_price' => '1']], 'a-1'))
            ->assertSessionHasErrors('invoice_no');

        $this->assertLedgerMatchesBalances();
        $this->get($this->panelUrl($this->tenant, "stok/urunler/{$product->uuid}"))->assertOk()->assertSee('Alış girişi')->assertSee('Alış iptali')->assertSee('100,00 TL');
    }

    public function test_purchase_lines_are_validated_and_scanner_codes_are_resolved(): void
    {
        $product = $this->createProduct('FLT-10', barcode: '8690000000017');

        // Barkod okuyucunun yazdığı değer ve öneri listesindeki "KOD · Ad" biçimi ürüne çözülür.
        $payload = $this->purchasePayload([], 'B-1');
        $payload['items'] = [
            ['product_code' => '8690000000017', 'quantity' => '2', 'unit_price' => '50'],
            ['product_code' => 'FLT-10 · Yağ filtresi', 'quantity' => '1', 'unit_price' => '50'],
            ['product_code' => '', 'quantity' => '', 'unit_price' => ''],
        ];
        $this->post($this->panelUrl($this->tenant, 'stok/alislar'), $payload)->assertSessionHasNoErrors();
        $invoice = $this->inTenant($this->tenant, fn () => PurchaseInvoice::query()->with('items')->sole());
        $this->assertCount(2, $invoice->items);
        $this->assertSame([$product->id, $product->id], $invoice->items->pluck('product_id')->all());

        // Adet biriminde ondalık miktar, sıfır miktar ve satır tutarını aşan indirim reddedilir.
        foreach ([['quantity' => '1,5', 'unit_price' => '10'], ['quantity' => '0', 'unit_price' => '10'], ['quantity' => '1', 'unit_price' => '10', 'discount_amount' => '11']] as $line) {
            $this->post($this->panelUrl($this->tenant, 'stok/alislar'), $this->purchasePayload([['product_id' => $product->id] + $line], 'B-'.uniqid()))
                ->assertSessionHasErrors();
        }
        $this->assertSame(1, $this->inTenant($this->tenant, fn () => PurchaseInvoice::query()->count()));
    }

    public function test_transfer_moves_stock_between_warehouses_in_one_transaction(): void
    {
        $product = $this->createProduct('AKU-60', opening: ['10', '1500']);
        $main = $this->mainWarehouse();
        $this->post($this->panelUrl($this->tenant, 'stok/depolar'), ['branch_id' => $main->branch_id, 'code' => 'raf2', 'name' => 'Raf 2'])->assertSessionHasNoErrors();
        $second = $this->inTenant($this->tenant, fn () => Warehouse::query()->where('code', 'RAF2')->sole());
        $this->assertFalse($second->is_default, 'Şubenin varsayılan deposu korunur.');

        $this->post($this->panelUrl($this->tenant, 'stok/transferler'), [
            'from_warehouse_id' => $main->id, 'to_warehouse_id' => $second->id, 'items' => [['product_code' => 'AKU-60', 'quantity' => '4']],
        ])->assertSessionHasNoErrors();

        $year = now('Europe/Istanbul')->year;
        $transfer = $this->inTenant($this->tenant, fn () => StockTransfer::query()->sole());
        $this->assertSame("TR{$year}-0001", $transfer->transfer_no);
        $this->assertSame(['6.000', '4.000'], [$this->balance($product, $main), $this->balance($product, $second)]);
        $this->assertSame(['10.000', '1500.0000'], $this->state($product), 'Transfer ortalama maliyeti değiştirmez.');

        // Yetersiz stokta hiçbir hareket yazılmaz ve numara harcanmaz.
        $this->post($this->panelUrl($this->tenant, 'stok/transferler'), [
            'from_warehouse_id' => $second->id, 'to_warehouse_id' => $main->id, 'items' => [['product_code' => 'AKU-60', 'quantity' => '5']],
        ])->assertSessionHasErrors('items');
        $this->assertSame(['6.000', '4.000'], [$this->balance($product, $main), $this->balance($product, $second)]);
        $this->post($this->panelUrl($this->tenant, 'stok/transferler'), [
            'from_warehouse_id' => $main->id, 'to_warehouse_id' => $main->id, 'items' => [['product_code' => 'AKU-60', 'quantity' => '1']],
        ])->assertSessionHasErrors('to_warehouse_id');

        // Stoklu depo pasifleştirilemez.
        $this->put($this->panelUrl($this->tenant, 'stok/depolar/RAF2'), ['name' => 'Raf 2', 'is_active' => '0'])->assertSessionHasErrors('is_active');
        $this->assertLedgerMatchesBalances();
    }

    public function test_count_difference_is_taken_against_the_balance_at_completion(): void
    {
        $product = $this->createProduct('BUJI-4', opening: ['6', '80']);
        $other = $this->createProduct('SİL-01', opening: ['3', '40']);
        $main = $this->mainWarehouse();
        $year = now('Europe/Istanbul')->year;

        $this->post($this->panelUrl($this->tenant, 'stok/sayimlar'), ['warehouse_id' => $main->id])->assertSessionHasNoErrors();
        $count = $this->inTenant($this->tenant, fn () => StockCount::query()->sole());
        $this->assertSame("SY{$year}-0001", $count->count_no);
        $this->post($this->panelUrl($this->tenant, 'stok/sayimlar'), ['warehouse_id' => $main->id])->assertSessionHasErrors('warehouse_id');

        // Sayım sürerken stok değişebilir: sayım başında 6, tamamlamada 8.
        $this->post($this->panelUrl($this->tenant, "stok/urunler/{$product->uuid}/duzeltme"), ['warehouse_id' => $main->id, 'direction' => 'in', 'quantity' => '2', 'reason' => ''])
            ->assertSessionHasErrors('reason');
        $this->post($this->panelUrl($this->tenant, "stok/urunler/{$product->uuid}/duzeltme"), ['warehouse_id' => $main->id, 'direction' => 'in', 'quantity' => '2', 'reason' => 'Bulunan kutu'])
            ->assertSessionHasNoErrors();

        $this->put($this->panelUrl($this->tenant, "stok/sayimlar/{$count->count_no}"), ['counted' => [$product->id => '5', $other->id => '']])->assertSessionHasNoErrors();
        $this->post($this->panelUrl($this->tenant, "stok/sayimlar/{$count->count_no}/tamamla"))->assertSessionHasNoErrors();

        $this->assertSame('5.000', $this->balance($product, $main));
        $this->assertSame('3.000', $this->balance($other, $main), 'Sayılmayan ürün değişmez.');
        $movement = $this->inTenant($this->tenant, fn () => StockMovement::query()->where('movement_type', MovementType::CountAdjustment->value)->sole());
        $this->assertSame('-3.000', (string) $movement->quantity);
        $this->assertSame(['5.000', '80.0000'], $this->state($product));
        $this->put($this->panelUrl($this->tenant, "stok/sayimlar/{$count->count_no}"), ['counted' => [$product->id => '1']])->assertSessionHasErrors('form');
        $this->get($this->panelUrl($this->tenant, "stok/sayimlar/{$count->count_no}"))->assertOk()->assertSee('Tamamlandı');
        $this->assertLedgerMatchesBalances();
    }

    public function test_critical_list_dashboard_search_and_ledger_immutability(): void
    {
        $product = $this->createProduct('FR-BALATA', opening: ['2', '300'], critical: '3', oem: '1K0698151');
        $this->createProduct('FR-DİSK', opening: ['9', '700'], critical: '3');

        $this->get($this->panelUrl($this->tenant, 'stok/kritik'))->assertOk()->assertSee('FR-BALATA')->assertDontSee('FR-DİSK');
        $this->get($this->panelUrl($this->tenant))->assertOk()->assertSee('Kritik stok');
        $this->get($this->panelUrl($this->tenant, 'ara?q=1K0698'))->assertOk()->assertSee('FR-BALATA');
        $this->get($this->panelUrl($this->tenant, 'stok?q=balata'))->assertOk()->assertSee('FR-BALATA')->assertDontSee('FR-DİSK');

        // Hareketi olan ürün silinmez; stok takibi değiştirilemez.
        $this->delete($this->panelUrl($this->tenant, "stok/urunler/{$product->uuid}"))->assertSessionHasErrors('form');
        $this->put($this->panelUrl($this->tenant, "stok/urunler/{$product->uuid}"), ['sku' => 'FR-BALATA', 'name' => 'Balata', 'unit_id' => $product->unit_id, 'is_stock_tracked' => '0'])
            ->assertSessionHasErrors('is_stock_tracked');
        $this->post($this->panelUrl($this->tenant, 'stok/urunler'), ['sku' => 'fr-balata', 'name' => 'Kopya', 'unit_id' => $product->unit_id])->assertSessionHasErrors('sku');

        $this->expectException(QueryException::class);
        $this->inTenant($this->tenant, fn () => DB::connection('tenant')->table('stock_movements')->update(['quantity' => 100]));
    }

    public function test_invoice_date_follows_istanbul_day_after_midnight(): void
    {
        // İstanbul 30.12.2026 00:30, UTC hâlâ 29.12.2026.
        $this->travelTo(Carbon::parse('2026-12-29 21:30:00', 'UTC'));
        $this->panelLogin($this->tenant, $this->ownerOf($this->tenant)->email, self::OWNER_PASSWORD);
        $product = $this->createProduct('BF-GECE');
        $items = [['product_id' => $product->id, 'quantity' => '1', 'unit_price' => '100', 'vat_rate' => '20']];

        $this->get($this->panelUrl($this->tenant, 'stok/alislar/yeni'))->assertOk()
            ->assertSee('name="invoice_date" value="2026-12-30"', false);

        $invoice = $this->createPurchase($items, 'GECE-1');
        $this->assertSame('2026-12-30', $invoice->invoice_date->toDateString());

        $this->post($this->panelUrl($this->tenant, 'stok/alislar'), ['invoice_date' => '2026-12-31'] + $this->purchasePayload($items, 'GECE-2'))
            ->assertSessionHasErrors('invoice_date');
    }

    public function test_untracked_product_writes_no_movements(): void
    {
        $product = $this->createProduct('HİZMET-YIKAMA', tracked: false);
        $invoice = $this->createPurchase([['product_id' => $product->id, 'quantity' => '1', 'unit_price' => '50']], 'C-1');
        $this->post($this->panelUrl($this->tenant, "stok/alislar/{$invoice->uuid}/kesinlestir"))->assertSessionHasNoErrors();

        $this->assertSame(0, $this->inTenant($this->tenant, fn () => StockMovement::query()->count()));
        $this->assertSame(1, $this->inTenant($this->tenant, fn () => ActivityLog::query()->where('event', 'stock.purchase_posted')->count()));
    }

    /** @param  array{0: string, 1: string}|null  $opening */
    private function createProduct(string $sku, ?array $opening = null, ?string $critical = null, ?string $barcode = null, ?string $oem = null, bool $tracked = true): Product
    {
        $unitId = $this->inTenant($this->tenant, fn () => Unit::query()->where('code', 'ADET')->value('id'));
        $payload = array_filter([
            'sku' => $sku, 'name' => $sku === 'FLT-10' ? 'Yağ filtresi' : 'Ürün '.$sku, 'unit_id' => $unitId, 'sale_price' => '250', 'vat_rate' => '20',
            'critical_level' => $critical, 'barcode' => $barcode, 'oem_no' => $oem, 'price_includes_vat' => '1', 'is_stock_tracked' => $tracked ? '1' : '0',
        ], fn ($v) => $v !== null);

        if ($opening !== null) {
            $payload += ['opening_quantity' => $opening[0], 'opening_cost' => $opening[1], 'opening_warehouse_id' => $this->mainWarehouse()->id];
        }

        $this->post($this->panelUrl($this->tenant, 'stok/urunler'), $payload)->assertSessionHasNoErrors();

        return $this->inTenant($this->tenant, fn () => Product::query()->where('sku', mb_strtoupper($sku, 'UTF-8'))->sole());
    }

    /** @param  list<array<string, mixed>>  $items */
    private function createPurchase(array $items, string $invoiceNo): PurchaseInvoice
    {
        $this->post($this->panelUrl($this->tenant, 'stok/alislar'), $this->purchasePayload($items, $invoiceNo))->assertSessionHasNoErrors();

        return $this->inTenant($this->tenant, fn () => PurchaseInvoice::query()->where('invoice_no', mb_strtoupper($invoiceNo, 'UTF-8'))->sole());
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private function purchasePayload(array $items, string $invoiceNo): array
    {
        $supplierId = $this->inTenant($this->tenant, fn () => Supplier::query()->value('id'));

        if ($supplierId === null) {
            $this->post($this->panelUrl($this->tenant, 'stok/tedarikciler'), ['company_name' => 'Parça Dünyası Ltd.', 'tax_number' => '1234567890'])->assertSessionHasNoErrors();
            $supplierId = $this->inTenant($this->tenant, fn () => Supplier::query()->value('id'));
        }

        return [
            'supplier_id' => $supplierId, 'warehouse_id' => $this->mainWarehouse()->id, 'invoice_no' => $invoiceNo,
            'invoice_date' => now('Europe/Istanbul')->toDateString(), 'items' => $items,
        ];
    }

    private function mainWarehouse(): Warehouse
    {
        return $this->inTenant($this->tenant, fn () => Warehouse::query()->where('branch_id', Branch::query()->where('is_default', true)->value('id'))->where('is_default', true)->sole());
    }

    /** @return array{string, string} toplam miktar ve ortalama maliyet */
    private function state(Product $product): array
    {
        return $this->inTenant($this->tenant, fn () => [
            (string) (ProductStock::query()->where('product_id', $product->id)->sum('quantity') ?: '0.000'),
            (string) Product::query()->findOrFail($product->id)->getRawOriginal('average_cost'),
        ]);
    }

    private function balance(Product $product, Warehouse $warehouse): string
    {
        return $this->inTenant($this->tenant, fn () => (string) ProductStock::query()->where('product_id', $product->id)->where('warehouse_id', $warehouse->id)->value('quantity'));
    }

    private function assertLedgerMatchesBalances(): void
    {
        $rows = $this->inTenant($this->tenant, fn () => DB::connection('tenant')->select(
            'SELECT ps.product_id, ps.warehouse_id, ps.quantity AS balance, COALESCE(SUM(sm.quantity), 0) AS ledger
             FROM product_stocks ps LEFT JOIN stock_movements sm ON sm.product_id = ps.product_id AND sm.warehouse_id = ps.warehouse_id
             GROUP BY ps.product_id, ps.warehouse_id, ps.quantity'
        ));

        foreach ($rows as $row) {
            $this->assertSame(bccomp((string) $row->balance, (string) $row->ledger, 3), 0, "Ürün {$row->product_id} depo {$row->warehouse_id}: bakiye {$row->balance}, defter {$row->ledger}");
        }
    }
}
