<?php

namespace Tests\Isolation;

use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductStock;
use App\Modules\Inventory\Models\PurchaseInvoice;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/**
 * Stokta işletme izolasyonu (Aşama 7): A'nın ürün, tedarikçi, alış, transfer ve sayım kayıtları B'de açılmaz,
 * aranamaz, değiştirilemez; B'nin işlemi A'nın stokunu ve numaralarını etkilemez.
 */
class StockIsolationTest extends TestCase
{
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    public function test_stock_records_of_tenant_a_never_open_or_change_on_tenant_b(): void
    {
        $a = $this->provisionTenant('stokizoa', 'profesyonel');
        $b = $this->provisionTenant('stokizob', 'profesyonel');

        // A: ürün (açılış stoku), ikinci depo, tedarikçi, alış faturası, transfer ve sayım
        $this->panelLogin($a, $this->ownerOf($a)->email, self::OWNER_PASSWORD);
        [$unitId, $warehouseId, $branchId] = $this->inTenant($a, fn () => [Unit::query()->where('code', 'ADET')->value('id'), Warehouse::query()->where('is_default', true)->value('id'), Warehouse::query()->where('is_default', true)->value('branch_id')]);
        $this->post($this->panelUrl($a, 'stok/urunler'), [
            'sku' => 'A-GIZLI', 'name' => 'A işletmesinin parçası', 'barcode' => '8691111111111', 'unit_id' => $unitId, 'is_stock_tracked' => '1',
            'opening_quantity' => '5', 'opening_cost' => '10', 'opening_warehouse_id' => $warehouseId,
        ])->assertSessionHasNoErrors();
        $this->post($this->panelUrl($a, 'stok/depolar'), ['branch_id' => $branchId, 'code' => 'A-RAF', 'name' => 'A rafı'])->assertSessionHasNoErrors();
        $this->post($this->panelUrl($a, 'stok/tedarikciler'), ['company_name' => 'A Tedarik'])->assertSessionHasNoErrors();
        $supplierId = $this->inTenant($a, fn () => Supplier::query()->value('id'));
        $this->post($this->panelUrl($a, 'stok/alislar'), [
            'supplier_id' => $supplierId, 'warehouse_id' => $warehouseId, 'invoice_no' => 'A-FTR-1', 'invoice_date' => now('Europe/Istanbul')->toDateString(),
            'items' => [['product_code' => 'A-GIZLI', 'quantity' => '1', 'unit_price' => '10']],
        ])->assertSessionHasNoErrors();
        $second = $this->inTenant($a, fn () => Warehouse::query()->where('code', 'A-RAF')->sole());
        $this->post($this->panelUrl($a, 'stok/transferler'), ['from_warehouse_id' => $warehouseId, 'to_warehouse_id' => $second->id, 'items' => [['product_code' => 'A-GIZLI', 'quantity' => '1']]])->assertSessionHasNoErrors();
        $this->post($this->panelUrl($a, 'stok/sayimlar'), ['warehouse_id' => $warehouseId])->assertSessionHasNoErrors();
        [$product, $supplier, $invoice, $transfer, $count] = $this->inTenant($a, fn () => [
            Product::query()->sole(), Supplier::query()->sole(), PurchaseInvoice::query()->sole(), StockTransfer::query()->sole(), StockCount::query()->sole(),
        ]);
        $this->post($this->panelUrl($a, 'cikis'));

        // B: sahibi A'nın her kaydını dener.
        $this->panelLogin($b, $this->ownerOf($b)->email, self::OWNER_PASSWORD);

        $this->get($this->panelUrl($b, "stok/urunler/{$product->uuid}"))->assertNotFound();
        $this->get($this->panelUrl($b, "stok/urunler/{$product->uuid}/duzenle"))->assertNotFound();
        $this->put($this->panelUrl($b, "stok/urunler/{$product->uuid}"), ['sku' => 'X', 'name' => 'X', 'unit_id' => 1])->assertNotFound();
        $this->delete($this->panelUrl($b, "stok/urunler/{$product->uuid}"))->assertNotFound();
        $this->post($this->panelUrl($b, "stok/urunler/{$product->uuid}/duzeltme"), ['warehouse_id' => 1, 'direction' => 'out', 'quantity' => '1', 'reason' => 'x'])->assertNotFound();
        $this->get($this->panelUrl($b, "stok/tedarikciler/{$supplier->uuid}/duzenle"))->assertNotFound();
        $this->get($this->panelUrl($b, "stok/alislar/{$invoice->uuid}"))->assertNotFound();
        $this->post($this->panelUrl($b, "stok/alislar/{$invoice->uuid}/kesinlestir"))->assertNotFound();
        $this->get($this->panelUrl($b, "stok/transferler/{$transfer->uuid}"))->assertNotFound();
        $this->put($this->panelUrl($b, 'stok/depolar/A-RAF'), ['name' => 'x'])->assertNotFound();

        // B'de aynı numaralı sayım kendi kaydıdır ve A'nın sayımı açılmaz; B'nin numarası da 0001'den başlar.
        $this->get($this->panelUrl($b, "stok/sayimlar/{$count->count_no}"))->assertNotFound();

        // Arama, liste, kritik stok ve barkod çözümü yalnız B'nin veritabanında çalışır.
        $this->get($this->panelUrl($b, 'stok?q=A-GIZLI'))->assertOk()->assertDontSee('A işletmesinin parçası');
        $this->get($this->panelUrl($b, 'ara?q=8691111111111'))->assertOk()->assertDontSee('A-GIZLI');
        $this->get($this->panelUrl($b, 'stok/hareketler'))->assertOk()->assertDontSee('A işletmesinin parçası');
        $this->get($this->panelUrl($b, 'stok/tedarikciler'))->assertOk()->assertDontSee('A Tedarik');
        $this->get($this->panelUrl($b, 'stok/depolar'))->assertOk()->assertDontSee('A rafı');

        $bWarehouse = $this->inTenant($b, fn () => Warehouse::query()->where('is_default', true)->value('id'));
        $this->post($this->panelUrl($b, 'stok/transferler'), ['from_warehouse_id' => $bWarehouse, 'to_warehouse_id' => $bWarehouse + 1, 'items' => [['product_code' => '8691111111111', 'quantity' => '1']]])
            ->assertSessionHasErrors();
        $this->post($this->panelUrl($b, 'stok/sayimlar'), ['warehouse_id' => $bWarehouse])->assertSessionHasNoErrors();
        $this->assertSame($count->count_no, $this->inTenant($b, fn () => StockCount::query()->value('count_no')));

        // A'nın stoku hiç değişmedi.
        $this->assertSame('5.000', $this->inTenant($a, fn () => (string) ProductStock::query()->where('product_id', $product->id)->sum('quantity')));
        $this->assertSame(0, $this->inTenant($b, fn () => Product::query()->count()));
    }
}
