<?php

namespace Tests\Feature\Inventory;

use App\Modules\Core\Enums\SettingType;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Enums\MovementType;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductStock;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Service\Enums\LineStatus;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Models\ServiceOrderItem;
use App\Modules\Vehicle\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/**
 * Servis satırı ile stok: parça satırı onaylanınca şubenin deposundan düşer, onaylı satır veya servis iptal
 * edilince çıkış maliyetiyle iade edilir; eksi stok izni kapalıyken eksik parçalı satır onaylanmaz.
 */
class ServiceStockTest extends TestCase
{
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    private Tenant $tenant;

    private Product $oil;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->provisionTenant('servisstok');
        $this->panelLogin($this->tenant, $this->ownerOf($this->tenant)->email, self::OWNER_PASSWORD);
        $this->oil = $this->product('YAG-5W30', 'Motor yağı 5W30', 'LT', ['10', '200']);
    }

    public function test_part_line_is_issued_on_approval_and_returned_on_cancel(): void
    {
        $order = $this->openService();
        $this->get($this->panelUrl($this->tenant, "servisler/{$order->uuid}/urun-bul?q=yag"))->assertOk()
            ->assertJsonPath('items.0.sku', 'YAG-5W30')->assertJsonPath('items.0.available', '10')->assertJsonMissingPath('items.0.average_cost');

        $this->addLine($order, ['product_code' => 'YAG-5W30 · Motor yağı 5W30', 'quantity' => '4,5'])->assertSessionHasNoErrors();
        $line = $this->inTenant($this->tenant, fn () => ServiceOrderItem::query()->sole());
        $this->assertSame([$this->oil->id, 'Motor yağı 5W30', LineStatus::Draft], [$line->product_id, $line->description, $line->status]);
        $this->assertSame('10.000', $this->balance(), 'Taslak satır stoktan düşmez.');

        $this->transition($order, 'in_progress')->assertSessionHasNoErrors();
        $line = $this->inTenant($this->tenant, fn () => ServiceOrderItem::query()->sole());
        $this->assertSame(LineStatus::Approved, $line->status);
        $this->assertSame('200.0000', (string) $line->getRawOriginal('unit_cost'));
        $this->assertSame('5.500', $this->balance());
        $issue = $this->inTenant($this->tenant, fn () => StockMovement::query()->where('movement_type', MovementType::ServiceIssue->value)->sole());
        $this->assertSame(['service_order_item', $line->id, '-4.500'], [$issue->source_type, (int) $issue->source_id, (string) $issue->quantity]);

        // Onaylı satır iptal edilince parça çıkış maliyetiyle depoya döner.
        $this->post($this->panelUrl($this->tenant, "servisler/{$order->uuid}/satirlar/{$line->id}/iptal"))->assertSessionHasNoErrors();
        $this->assertSame('10.000', $this->balance());
        $return = $this->inTenant($this->tenant, fn () => StockMovement::query()->where('movement_type', MovementType::ServiceReturn->value)->sole());
        $this->assertSame([$issue->id, '4.500', '200.0000'], [$return->reversal_of_id, (string) $return->quantity, (string) $return->getRawOriginal('unit_cost')]);

        $this->get($this->panelUrl($this->tenant, "servisler/{$order->uuid}"))->assertOk()->assertSee('YAG-5W30');
    }

    public function test_line_with_missing_stock_is_not_approved_and_message_names_the_part(): void
    {
        $order = $this->openService();
        $this->addLine($order, ['product_code' => 'YAG-5W30', 'quantity' => '12'])->assertSessionHasNoErrors();
        $this->addLine($order, ['line_type' => 'labor', 'description' => 'Yağ değişimi', 'quantity' => '1'])->assertSessionHasNoErrors();

        $response = $this->transition($order, 'in_progress')->assertSessionHasErrors('service');
        $message = session('errors')->first('service');
        $this->assertStringContainsString('Motor yağı 5W30 (YAG-5W30)', $message);
        $this->assertStringContainsString('10 Litre var, 12 Litre gerekiyor, 2 Litre eksik', $message);
        $this->assertSame(ServiceStatus::Received, $this->fresh($order)->status);
        $this->assertSame(0, $this->inTenant($this->tenant, fn () => ServiceOrderItem::query()->where('status', LineStatus::Approved->value)->count()), 'Hiçbir satır onaylanmaz.');
        $this->assertSame('10.000', $this->balance());
        unset($response);

        // Eksi stok izni açıkken onaylanır, stok eksiye düşer ve kritik stok ekranında işaretlenir.
        $this->inTenant($this->tenant, fn () => app(TenantSettings::class)->set(TenantSettings::NEGATIVE_STOCK_ALLOWED, true, SettingType::Boolean, null));
        $this->transition($order, 'in_progress')->assertSessionHasNoErrors();
        $this->assertSame('-2.000', $this->balance());
        $this->get($this->panelUrl($this->tenant, 'stok/kritik'))->assertOk()->assertSee('Eksi bakiyeli depolar')->assertSee('-2');
        $this->get($this->panelUrl($this->tenant))->assertOk()->assertSee('Eksi stok');
    }

    public function test_cancelling_the_service_returns_issued_parts_and_cancels_their_lines(): void
    {
        $order = $this->openService();
        $filter = $this->product('FLT-01', 'Yağ filtresi', 'ADET', ['5', '90']);
        $this->addLine($order, ['product_code' => 'YAG-5W30', 'quantity' => '4'])->assertSessionHasNoErrors();
        $this->addLine($order, ['product_code' => 'FLT-01', 'quantity' => '1'])->assertSessionHasNoErrors();
        $this->addLine($order, ['product_code' => 'FLT-01', 'quantity' => '1,5'])->assertSessionHasErrors('quantity');
        $this->addLine($order, ['product_code' => 'YOK-999', 'quantity' => '1'])->assertSessionHasErrors('product_code');
        $this->addLine($order, ['line_type' => 'labor', 'description' => 'Bakım işçiliği', 'quantity' => '1'])->assertSessionHasNoErrors();

        $this->transition($order, 'in_progress')->assertSessionHasNoErrors();
        $this->assertSame(['6.000', '4.000'], [$this->balance(), $this->balance($filter)]);

        $this->transition($order, 'cancelled', ['reason' => 'Müşteri vazgeçti'])->assertSessionHasNoErrors();
        $this->assertSame(['10.000', '5.000'], [$this->balance(), $this->balance($filter)]);
        $statuses = $this->inTenant($this->tenant, fn () => ServiceOrderItem::query()->orderBy('id')->pluck('status')->all());
        $this->assertSame([LineStatus::Cancelled, LineStatus::Cancelled, LineStatus::Approved], $statuses, 'İşçilik satırı geçmiş için kalır.');
        $this->assertSame(2, $this->inTenant($this->tenant, fn () => StockMovement::query()->where('movement_type', MovementType::ServiceReturn->value)->count()));
    }

    public function test_customer_approval_issues_parts_and_only_own_branch_warehouse_can_be_used(): void
    {
        $order = $this->openService();
        $this->addLine($order, ['product_code' => 'YAG-5W30', 'quantity' => '2'])->assertSessionHasNoErrors();

        $this->post($this->panelUrl($this->tenant, "servisler/{$order->uuid}/onay"), ['description' => 'Yağ', 'channel' => 'phone', 'lock_version' => $this->fresh($order)->lock_version])->assertSessionHasNoErrors();
        $approval = $this->inTenant($this->tenant, fn () => $order->approvals()->sole());
        $this->post($this->panelUrl($this->tenant, "servisler/{$order->uuid}/onay/{$approval->id}"), ['decision' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame('8.000', $this->balance());

        $foreign = $this->inTenant($this->tenant, function (): Warehouse {
            $branch = Branch::query()->create(['code' => 'ANK', 'name' => 'Ankara', 'is_default' => false, 'is_active' => true]);

            return Warehouse::query()->create(['branch_id' => $branch->id, 'code' => 'ANK-1', 'name' => 'Ankara depo', 'is_default' => true, 'is_active' => true]);
        });
        $this->addLine($order, ['product_code' => 'YAG-5W30', 'quantity' => '1', 'warehouse_id' => $foreign->id])->assertSessionHasErrors('warehouse_id');
    }

    private function product(string $sku, string $name, string $unit, array $opening): Product
    {
        [$unitId, $warehouseId] = $this->inTenant($this->tenant, fn () => [Unit::query()->where('code', $unit)->value('id'), Warehouse::query()->where('is_default', true)->value('id')]);
        $this->post($this->panelUrl($this->tenant, 'stok/urunler'), [
            'sku' => $sku, 'name' => $name, 'unit_id' => $unitId, 'is_stock_tracked' => '1',
            'opening_quantity' => $opening[0], 'opening_cost' => $opening[1], 'opening_warehouse_id' => $warehouseId,
        ])->assertSessionHasNoErrors();

        return $this->inTenant($this->tenant, fn () => Product::query()->where('sku', $sku)->sole());
    }

    private function openService(): ServiceOrder
    {
        $this->post($this->panelUrl($this->tenant, 'musteriler'), ['type' => 'individual', 'first_name' => 'Ali', 'last_name' => 'Veli', 'phone' => '0532 765 43 21'])->assertSessionHasNoErrors();
        $customer = $this->inTenant($this->tenant, fn () => Customer::query()->latest('id')->firstOrFail());
        $this->post($this->panelUrl($this->tenant, 'araclar'), ['owner_mode' => 'existing', 'customer_id' => $customer->id, 'plate' => '34 STK '.random_int(10, 99)])->assertSessionHasNoErrors();
        $vehicle = $this->inTenant($this->tenant, fn () => Vehicle::query()->latest('id')->firstOrFail());
        $this->post($this->panelUrl($this->tenant, 'servisler'), ['vehicle_mode' => 'existing', 'vehicle_id' => $vehicle->id, 'complaint' => 'Bakım', 'priority' => 'normal'])->assertSessionHasNoErrors();

        return $this->inTenant($this->tenant, fn () => ServiceOrder::query()->latest('id')->firstOrFail());
    }

    /** @param  array<string, mixed>  $data */
    private function addLine(ServiceOrder $order, array $data): TestResponse
    {
        return $this->post($this->panelUrl($this->tenant, "servisler/{$order->uuid}/satirlar"), $data + ['line_type' => 'part']);
    }

    /** @param  array<string, mixed>  $data */
    private function transition(ServiceOrder $order, string $to, array $data = []): TestResponse
    {
        return $this->post($this->panelUrl($this->tenant, "servisler/{$order->uuid}/durum"), ['to' => $to, 'lock_version' => $this->fresh($order)->lock_version] + $data);
    }

    private function fresh(ServiceOrder $order): ServiceOrder
    {
        return $this->inTenant($this->tenant, fn () => ServiceOrder::query()->findOrFail($order->id));
    }

    private function balance(?Product $product = null): string
    {
        $product ??= $this->oil;

        return $this->inTenant($this->tenant, fn () => (string) ProductStock::query()->where('product_id', $product->id)->sum('quantity'));
    }
}
