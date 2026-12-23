<?php

namespace Tests\Feature\Inventory;

use App\Modules\Core\Enums\SettingType;
use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Support\PermissionCatalog;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Platform\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/**
 * Stok yetkileri: stok.goruntule liste ve kart, stok.yonet kart/depo/tedarikçi/transfer, alışlar ayrıca
 * maliyet.goruntule, stok.sayim sayım ve elle düzeltme. Maliyet alanları yalnız maliyet.goruntule ile görünür.
 */
class StockAccessTest extends TestCase
{
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    private Tenant $tenant;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->provisionTenant('stokyetki');
        $this->inTenant($this->tenant, fn () => app(TenantSettings::class)->set(TenantSettings::TECHNICIAN_LOGIN, true, SettingType::Boolean, null));
        $this->panelLogin($this->tenant, $this->ownerOf($this->tenant)->email, self::OWNER_PASSWORD);

        [$unitId, $warehouseId] = $this->inTenant($this->tenant, fn () => [Unit::query()->where('code', 'ADET')->value('id'), Warehouse::query()->where('is_default', true)->value('id')]);
        $this->post($this->panelUrl($this->tenant, 'stok/urunler'), [
            'sku' => 'GIZLI-1', 'name' => 'Amortisör', 'unit_id' => $unitId, 'is_stock_tracked' => '1', 'purchase_price' => '4321,55',
            'opening_quantity' => '3', 'opening_cost' => '1234,5678', 'opening_warehouse_id' => $warehouseId,
        ])->assertSessionHasNoErrors();
        $this->product = $this->inTenant($this->tenant, fn () => Product::query()->sole());
        $this->post($this->panelUrl($this->tenant, 'cikis'));
    }

    public function test_technician_sees_quantities_but_never_costs_and_cannot_change_stock(): void
    {
        $this->login('usta@stokyetki.example.test', ['teknisyen'], technician: true);

        $this->get($this->panelUrl($this->tenant, 'stok'))->assertOk()->assertSee('GIZLI-1')->assertDontSee('Ort. maliyet')->assertDontSee('1.234,57');
        $this->get($this->panelUrl($this->tenant, "stok/urunler/{$this->product->uuid}"))->assertOk()->assertSee('Amortisör')
            ->assertDontSee('Ortalama maliyet')->assertDontSee('4.321,55')->assertDontSee('1.234,57');
        $this->get($this->panelUrl($this->tenant, 'stok/hareketler'))->assertOk()->assertDontSee('Birim maliyet');

        foreach (['stok/urunler/yeni', 'stok/alislar', 'stok/tedarikciler', 'stok/transferler', 'stok/sayimlar'] as $path) {
            $this->get($this->panelUrl($this->tenant, $path))->assertForbidden();
        }
        $this->post($this->panelUrl($this->tenant, "stok/urunler/{$this->product->uuid}/duzeltme"), ['warehouse_id' => 1, 'direction' => 'out', 'quantity' => '1', 'reason' => 'x'])->assertForbidden();
        $this->assertGreaterThan(0, $this->inTenant($this->tenant, fn () => ActivityLog::query()->where('event', 'auth.forbidden')->count()));
    }

    public function test_store_keeper_manages_stock_and_sees_costs(): void
    {
        $this->login('depo@stokyetki.example.test', ['depo']);

        $this->get($this->panelUrl($this->tenant, "stok/urunler/{$this->product->uuid}"))->assertOk()->assertSee('Ortalama maliyet')->assertSee('1.234,56 TL');
        foreach (['stok/urunler/yeni', 'stok/alislar', 'stok/alislar/yeni', 'stok/tedarikciler', 'stok/transferler/yeni', 'stok/sayimlar', 'stok/depolar'] as $path) {
            $this->get($this->panelUrl($this->tenant, $path))->assertOk();
        }
        $this->get($this->panelUrl($this->tenant, 'ara?q=GIZLI'))->assertOk()->assertSee('GIZLI-1');
    }

    public function test_advisor_reads_stock_without_costs_and_accountant_reads_costs_without_managing(): void
    {
        $this->login('danisman@stokyetki.example.test', ['servis_danismani']);
        $this->get($this->panelUrl($this->tenant, 'stok'))->assertOk()->assertDontSee('Ort. maliyet');
        $this->get($this->panelUrl($this->tenant, 'stok/urunler/yeni'))->assertForbidden();
        $this->put($this->panelUrl($this->tenant, "stok/urunler/{$this->product->uuid}"), ['sku' => 'X', 'name' => 'X', 'unit_id' => 1])->assertForbidden();
        $this->post($this->panelUrl($this->tenant, 'cikis'));

        $this->login('muhasebe@stokyetki.example.test', ['muhasebe']);
        $this->get($this->panelUrl($this->tenant, 'stok'))->assertOk()->assertSee('Ort. maliyet');
        $this->get($this->panelUrl($this->tenant, 'stok/alislar'))->assertForbidden();
        $this->post($this->panelUrl($this->tenant, 'stok/sayimlar'), ['warehouse_id' => 1])->assertForbidden();
    }

    public function test_cost_fields_cannot_be_written_without_cost_permission(): void
    {
        // Stok yöneten ama maliyet yetkisi olmayan özel rol alış fiyatı ve açılış maliyeti yazamaz.
        $this->inTenant($this->tenant, function (): void {
            $role = Role::query()->create(['name' => 'raf_sorumlusu', 'label' => 'Raf sorumlusu', 'guard_name' => PermissionCatalog::GUARD, 'is_system' => false]);
            $role->givePermissionTo(['stok.goruntule', 'stok.yonet']);
        });
        $this->login('raf@stokyetki.example.test', ['raf_sorumlusu']);
        $unitId = $this->product->unit_id;

        $this->get($this->panelUrl($this->tenant, 'stok/urunler/yeni'))->assertOk()->assertDontSee('Alış fiyatı')->assertDontSee('Açılış stoku');
        $this->put($this->panelUrl($this->tenant, "stok/urunler/{$this->product->uuid}"), ['sku' => 'GIZLI-1', 'name' => 'Amortisör ön', 'unit_id' => $unitId, 'is_stock_tracked' => '1', 'purchase_price' => '1'])
            ->assertSessionHasNoErrors();
        $fresh = $this->inTenant($this->tenant, fn () => Product::query()->findOrFail($this->product->id));
        $this->assertSame(['Amortisör ön', '4321.55'], [$fresh->name, (string) $fresh->getRawOriginal('purchase_price')]);
        $this->get($this->panelUrl($this->tenant, 'stok/alislar'))->assertForbidden();
    }

    /** @param  list<string>  $roles */
    private function login(string $email, array $roles, bool $technician = false): void
    {
        $user = $this->addStaff($this->tenant, $email, $roles, $technician);
        $this->panelLogin($this->tenant, $user->email, self::STAFF_PASSWORD)->assertRedirect();
    }
}
