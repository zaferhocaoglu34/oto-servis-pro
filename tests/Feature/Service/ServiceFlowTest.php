<?php

namespace Tests\Feature\Service;

use App\Modules\Appointment\Enums\AppointmentStatus;
use App\Modules\Appointment\Models\Appointment;
use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\Employee;
use App\Modules\Customer\Models\Customer;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Service\Enums\LineStatus;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Models\ServiceOrderItem;
use App\Modules\Service\Models\ServiceOrderStatusHistory;
use App\Modules\Service\Support\LaborCatalog;
use App\Modules\Vehicle\Models\Vehicle;
use App\Modules\Vehicle\Models\VehicleKmLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/**
 * Servis kabul ve takip akışı: kabul, ön kontrol, takip no, satırlar, müşteri onayı, durum geçişleri,
 * teslim, iptal ve eşzamanlı düzenleme koruması.
 */
class ServiceFlowTest extends TestCase
{
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    private Tenant $tenant;

    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->provisionTenant('servisoto');
        $this->panelLogin($this->tenant, $this->ownerOf($this->tenant)->email, self::OWNER_PASSWORD);
        $this->vehicle = $this->registerVehicle('34 SRV 01', 50000);
    }

    public function test_intake_opens_service_with_tracking_no_inspection_km_and_history(): void
    {
        $year = now('Europe/Istanbul')->year;

        $response = $this->post($this->panelUrl($this->tenant, 'servisler'), [
            'vehicle_mode' => 'existing', 'vehicle_id' => $this->vehicle->id, 'intake_km' => 51200,
            'complaint' => 'Ön takımdan ses geliyor', 'priority' => 'urgent', 'promised_at' => now('Europe/Istanbul')->addDay()->format('Y-m-d\TH:i'),
            'fuel_level' => 3, 'hasar' => ['hood:scratch', 'left_front_door:dent', 'hood:scratch'], 'items_left' => 'Stepne, kriko',
        ])->assertSessionHasNoErrors();

        $order = $this->inTenant($this->tenant, fn () => ServiceOrder::query()->with(['inspection', 'history'])->sole());
        $response->assertRedirect($this->panelUrl($this->tenant, "servisler/{$order->uuid}"));

        $this->assertSame("S{$year}-000001", $order->tracking_no);
        $this->assertSame(ServiceStatus::Received, $order->status);
        $this->assertSame($this->vehicle->customer_id, $order->customer_id);
        $this->assertSame(51200, $order->intake_km);
        $this->assertSame(3, $order->inspection->fuel_level);
        $this->assertEquals([['zone' => 'hood', 'type' => 'scratch'], ['zone' => 'left_front_door', 'type' => 'dent']], $order->inspection->damage_marks);
        $this->assertCount(1, $order->history);
        $this->assertNull($order->history->first()->from_status);
        $this->assertSame(ServiceStatus::Received, $order->history->first()->to_status);

        [$km, $log] = $this->inTenant($this->tenant, fn () => [Vehicle::query()->findOrFail($this->vehicle->id)->current_km, VehicleKmLog::query()->latest('id')->first()]);
        $this->assertSame(51200, $km);
        $this->assertSame('service_order', $log->source_type);
        $this->assertSame($order->id, $log->source_id);
        $this->assertSame(1, $this->inTenant($this->tenant, fn () => ActivityLog::query()->where('event', 'service.opened')->count()));

        $this->get($this->panelUrl($this->tenant, "servisler/{$order->uuid}"))->assertOk()
            ->assertSee("S{$year}-000001")->assertSee('Araç kabul')->assertSee('Acil')->assertSee('Stepne, kriko');
        $this->get($this->panelUrl($this->tenant, "servisler/{$order->uuid}/yazdir"))->assertOk()->assertSee('İŞ EMRİ')->assertSee('Kaput (Çizik)', false);
        $this->get($this->panelUrl($this->tenant, 'servisler'))->assertOk()->assertSee('34 SRV 01');
        $this->get($this->panelUrl($this->tenant, 'servisler?gorunum=tablo'))->assertOk()->assertSee("S{$year}-000001");
        $this->get($this->panelUrl($this->tenant, "araclar/{$this->vehicle->uuid}"))->assertOk()->assertSee("S{$year}-000001");
        $customer = $this->inTenant($this->tenant, fn () => Customer::query()->findOrFail($this->vehicle->customer_id));
        $this->get($this->panelUrl($this->tenant, "musteriler/{$customer->uuid}"))->assertOk()->assertSee("S{$year}-000001");
    }

    public function test_quick_customer_and_vehicle_are_created_with_the_service_or_not_at_all(): void
    {
        $payload = [
            'vehicle_mode' => 'new_both', 'complaint' => 'Periyodik bakım', 'priority' => 'normal', 'intake_km' => 1200,
            'new_customer' => ['type' => 'individual', 'first_name' => 'Hızlı', 'last_name' => 'Müşteri', 'phone' => '0533 222 33 44'],
            'new_vehicle' => ['plate' => '06 HZL 06'],
        ];

        // Randevu servise dönüşmüşse kayıt transaction içinde reddedilir: müşteri ve araç da açılmaz.
        $closed = $this->inTenant($this->tenant, fn () => Appointment::query()->create([
            'branch_id' => DB::connection('tenant')->table('branches')->value('id'), 'contact_name' => 'X',
            'starts_at' => now(), 'ends_at' => now()->addHour(), 'status' => AppointmentStatus::Cancelled,
        ]));
        $this->post($this->panelUrl($this->tenant, 'servisler'), $payload + ['appointment_id' => $closed->id])->assertSessionHasErrors('appointment_id');
        $this->assertSame([1, 1, 0], $this->counts());

        $this->post($this->panelUrl($this->tenant, 'servisler'), $payload)->assertSessionHasNoErrors();
        $this->assertSame([2, 2, 1], $this->counts());
        $order = $this->inTenant($this->tenant, fn () => ServiceOrder::query()->with('vehicle')->sole());
        $this->assertSame('06HZL06', $order->vehicle->plate);
        $this->assertSame(1200, $order->vehicle->current_km);

        // Kayıtlı müşteriye yeni araç
        $this->post($this->panelUrl($this->tenant, 'servisler'), [
            'vehicle_mode' => 'new_vehicle', 'customer_id' => $this->vehicle->customer_id, 'complaint' => 'Lastik', 'priority' => 'normal',
            'new_vehicle' => ['plate' => '35 YNI 35'],
        ])->assertSessionHasNoErrors();
        $this->assertSame([2, 3, 2], $this->counts());
    }

    public function test_lower_intake_km_and_second_open_service_need_confirmation(): void
    {
        $base = ['vehicle_mode' => 'existing', 'vehicle_id' => $this->vehicle->id, 'complaint' => 'Yağ değişimi', 'priority' => 'normal'];

        $this->post($this->panelUrl($this->tenant, 'servisler'), $base + ['intake_km' => 40000])->assertSessionHasErrors('intake_km');
        $this->assertSame(0, $this->inTenant($this->tenant, fn () => ServiceOrder::query()->count()), 'Kilometre hatasında servis açılmamalı.');

        $this->post($this->panelUrl($this->tenant, 'servisler'), $base + ['intake_km' => 40000, 'confirm_km_rollback' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue($this->inTenant($this->tenant, fn () => VehicleKmLog::query()->latest('id')->first()->is_rollback_warning));

        $this->post($this->panelUrl($this->tenant, 'servisler'), $base)->assertSessionHasErrors('confirm_open_service');
        $this->post($this->panelUrl($this->tenant, 'servisler'), $base + ['confirm_open_service' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(2, $this->inTenant($this->tenant, fn () => ServiceOrder::query()->count()));

        $this->getJson($this->panelUrl($this->tenant, 'servisler/arac-bul?plaka=34srv01'))->assertOk()
            ->assertJsonPath('found', true)->assertJsonCount(2, 'open_services');
        $this->getJson($this->panelUrl($this->tenant, 'servisler/arac-bul?plaka=34YOK99'))->assertOk()->assertJsonPath('found', false);
    }

    public function test_full_flow_with_lines_approval_and_delivery(): void
    {
        $order = $this->openService();
        $definition = $this->inTenant($this->tenant, fn () => app(LaborCatalog::class)
            ->addDefinition(['code' => 'bkm-01', 'name' => 'Periyodik bakım'], $this->owner()));

        $this->post($this->panelUrl($this->tenant, "servisler/{$order->uuid}/satirlar"), ['line_type' => 'labor', 'labor_definition_id' => $definition->id, 'quantity' => '1'])->assertSessionHasNoErrors();
        $this->post($this->panelUrl($this->tenant, "servisler/{$order->uuid}/satirlar"), ['line_type' => 'part', 'description' => 'Motor yağı 5W30', 'quantity' => '4,5'])->assertSessionHasNoErrors();
        $this->post($this->panelUrl($this->tenant, "servisler/{$order->uuid}/satirlar"), ['line_type' => 'part', 'quantity' => '1'])->assertSessionHasErrors('description');
        $this->post($this->panelUrl($this->tenant, "servisler/{$order->uuid}/satirlar"), ['line_type' => 'part', 'description' => 'X', 'quantity' => '0'])->assertSessionHasErrors('quantity');

        $lines = $this->inTenant($this->tenant, fn () => ServiceOrderItem::query()->orderBy('sort_order')->get());
        $this->assertSame(['Periyodik bakım', 'Motor yağı 5W30'], $lines->pluck('description')->all());
        $this->assertSame('4.500', $lines[1]->quantity);
        $this->assertSame('0.00', $lines[1]->unit_price);
        $this->assertSame(LineStatus::Draft, $lines[1]->status);

        // Taslak satır varken "Teslime hazır" olmaz; doğrudan "İşlemde" geçişi yalnız onay istenmeden önce satırları kesinleştirir.
        $this->transition($order, 'diagnosing')->assertSessionHasNoErrors();
        $this->post($this->panelUrl($this->tenant, "servisler/{$order->uuid}/tespit"), ['diagnosis' => 'Rotil boşluğu'])->assertSessionHasNoErrors();

        $this->post($this->panelUrl($this->tenant, "servisler/{$order->uuid}/onay"), [
            'description' => 'Bakım ve yağ', 'channel' => 'phone', 'lock_version' => $this->version($order),
        ])->assertSessionHasNoErrors();
        $order = $this->fresh($order);
        $this->assertSame(ServiceStatus::AwaitingApproval, $order->status);
        $approval = $this->inTenant($this->tenant, fn () => $order->approvals()->sole());
        $this->assertSame('0.00', $approval->amount);

        // Onay bekleyen bir istek varken "İşlemde" geçişi engellenir.
        $this->transition($order, 'in_progress')->assertSessionHasErrors('service');

        $this->post($this->panelUrl($this->tenant, "servisler/{$order->uuid}/onay/{$approval->id}"), ['decision' => 'approved', 'note' => 'Telefonla onayladı'])->assertSessionHasNoErrors();
        $order = $this->fresh($order);
        $this->assertSame(ServiceStatus::InProgress, $order->status);
        $this->assertSame(2, $this->inTenant($this->tenant, fn () => ServiceOrderItem::query()->where('status', LineStatus::Approved->value)->count()));

        // Onaylı satır silinmez, iptal edilir.
        $this->delete($this->panelUrl($this->tenant, "servisler/{$order->uuid}/satirlar/{$lines[1]->id}"))->assertSessionHasErrors('line');
        $this->post($this->panelUrl($this->tenant, "servisler/{$order->uuid}/satirlar/{$lines[1]->id}/iptal"))->assertSessionHasNoErrors();
        $this->assertSame(LineStatus::Cancelled, $this->inTenant($this->tenant, fn () => ServiceOrderItem::query()->findOrFail($lines[1]->id)->status));

        $this->transition($order, 'quality_check')->assertSessionHasNoErrors();
        $this->transition($this->fresh($order), 'ready', ['confirm_zero_price' => '1'])->assertSessionHasNoErrors();
        $this->assertNotNull($this->inTenant($this->tenant, fn () => $this->fresh($order)->completed_at));

        $this->transition($order, 'delivered')->assertSessionHasErrors(['delivered_to_name', 'delivery_km']);
        $this->transition($order, 'delivered', ['delivered_to_name' => 'Ayşe Yılmaz', 'delivery_km' => 50040])->assertSessionHasNoErrors();

        $order = $this->fresh($order);
        $this->assertSame(ServiceStatus::Delivered, $order->status);
        $this->assertSame('Ayşe Yılmaz', $order->delivered_to_name);
        $this->assertSame(50040, $order->delivery_km);
        $this->assertNotNull($this->inTenant($this->tenant, fn () => $order->delivered_at));
        $this->assertSame(50040, $this->inTenant($this->tenant, fn () => Vehicle::query()->findOrFail($this->vehicle->id)->current_km));

        $statuses = $this->inTenant($this->tenant, fn () => ServiceOrderStatusHistory::query()->where('service_order_id', $order->id)->orderBy('id')->pluck('to_status')->map->value->all());
        $this->assertSame(['received', 'diagnosing', 'awaiting_approval', 'in_progress', 'quality_check', 'ready', 'delivered'], $statuses);

        // Teslim edilen servis kapanmıştır.
        $this->transition($order, 'in_progress')->assertSessionHasErrors('service');
        $this->post($this->panelUrl($this->tenant, "servisler/{$order->uuid}/satirlar"), ['line_type' => 'part', 'description' => 'Geç', 'quantity' => '1'])->assertSessionHasErrors('line');
        $this->get($this->panelUrl($this->tenant, "servisler/{$order->uuid}/duzenle"))->assertRedirect();
        $this->assertSame(6, $this->inTenant($this->tenant, fn () => ActivityLog::query()->where('event', 'service.status_changed')->count()));
    }

    public function test_steps_can_be_skipped_and_allowed_back_steps_work(): void
    {
        $order = $this->openService();
        $this->post($this->panelUrl($this->tenant, "servisler/{$order->uuid}/satirlar"), ['line_type' => 'labor', 'description' => 'Fren balatası', 'quantity' => '1']);

        $this->transition($order, 'delivered', ['delivered_to_name' => 'X', 'delivery_km' => 50000])->assertSessionHasErrors('service');
        $this->transition($order, 'ready')->assertSessionHasErrors('service');

        // Kabulden doğrudan "İşlemde": taslak satırlar onaylanır.
        $this->transition($order, 'in_progress')->assertSessionHasNoErrors();
        $this->assertSame(0, $this->inTenant($this->tenant, fn () => ServiceOrderItem::query()->where('status', 'draft')->count()));

        // İşlemdeyken eklenen taslak satır "Teslime hazır"ı engeller.
        $this->post($this->panelUrl($this->tenant, "servisler/{$order->uuid}/satirlar"), ['line_type' => 'labor', 'description' => 'Ek iş', 'quantity' => '1']);
        $this->transition($this->fresh($order), 'ready')->assertSessionHasErrors('service');
        $extra = $this->inTenant($this->tenant, fn () => ServiceOrderItem::query()->where('status', 'draft')->sole());
        $this->delete($this->panelUrl($this->tenant, "servisler/{$order->uuid}/satirlar/{$extra->id}"))->assertSessionHasNoErrors();

        $this->transition($this->fresh($order), 'ready', ['confirm_zero_price' => '1'])->assertSessionHasNoErrors();
        $this->transition($this->fresh($order), 'in_progress', ['reason' => 'Ek iş'])->assertSessionHasNoErrors();
        $this->assertNull($this->inTenant($this->tenant, fn () => $this->fresh($order)->completed_at), 'Geri dönüşte tamamlanma zamanı silinmeli.');
        $this->transition($this->fresh($order), 'quality_check')->assertSessionHasNoErrors();
        $this->transition($this->fresh($order), 'in_progress')->assertSessionHasNoErrors();
        $this->transition($this->fresh($order), 'waiting_parts')->assertSessionHasNoErrors();
        $this->transition($this->fresh($order), 'quality_check')->assertSessionHasErrors('service');
    }

    public function test_cancel_requires_a_reason_and_closes_the_service(): void
    {
        $order = $this->openService();

        $this->transition($order, 'cancelled')->assertSessionHasErrors('reason');
        $this->transition($order, 'cancelled', ['reason' => 'Müşteri vazgeçti'])->assertSessionHasNoErrors();

        $order = $this->fresh($order);
        $this->assertSame(ServiceStatus::Cancelled, $order->status);
        $this->assertSame('Müşteri vazgeçti', $order->cancel_reason);
        $this->assertSame('Müşteri vazgeçti', $this->inTenant($this->tenant, fn () => ServiceOrderStatusHistory::query()->latest('id')->first()->note));
        $this->transition($order, 'received')->assertSessionHasErrors('service');
    }

    public function test_stale_version_is_rejected_on_transition_and_edit(): void
    {
        $order = $this->openService();
        $stale = $order->lock_version;

        $this->transition($order, 'diagnosing')->assertSessionHasNoErrors();

        $this->post($this->panelUrl($this->tenant, "servisler/{$order->uuid}/durum"), ['to' => 'in_progress', 'lock_version' => $stale])
            ->assertSessionHasErrors('service');
        $this->put($this->panelUrl($this->tenant, "servisler/{$order->uuid}"), [
            'complaint' => 'Değişti', 'priority' => 'normal', 'lock_version' => $stale,
        ])->assertSessionHasErrors();
        $this->assertSame(ServiceStatus::Diagnosing, $this->fresh($order)->status);

        $this->put($this->panelUrl($this->tenant, "servisler/{$order->uuid}"), [
            'complaint' => 'Değişti', 'priority' => 'urgent', 'lock_version' => $this->version($order),
        ])->assertSessionHasNoErrors();
        $this->assertSame('Değişti', $this->fresh($order)->complaint);
    }

    public function test_search_finds_services_by_tracking_no_and_plate(): void
    {
        $order = $this->openService();
        $number = (int) substr($order->tracking_no, -6);

        $this->getJson($this->panelUrl($this->tenant, "ara?q={$number}"))->assertOk()->assertJsonPath('services.0.label', $order->tracking_no);
        $this->getJson($this->panelUrl($this->tenant, 'ara?q='.strtolower($order->tracking_no)))->assertOk()->assertJsonPath('services.0.label', $order->tracking_no);
        $this->get($this->panelUrl($this->tenant, 'ara?q='.$order->tracking_no))->assertOk()->assertSee('Servisler');
        $this->get($this->panelUrl($this->tenant, 'servisler?gorunum=tablo&q=34SRV'))->assertOk()->assertSee($order->tracking_no);
        $this->get($this->panelUrl($this->tenant, 'servisler?gorunum=tablo&q=99XX'))->assertOk()->assertDontSee($order->tracking_no);
    }

    private function openService(): ServiceOrder
    {
        $this->post($this->panelUrl($this->tenant, 'servisler'), [
            'vehicle_mode' => 'existing', 'vehicle_id' => $this->vehicle->id, 'complaint' => 'Bakım', 'priority' => 'normal', 'confirm_open_service' => '1',
        ])->assertSessionHasNoErrors();

        return $this->inTenant($this->tenant, fn () => ServiceOrder::query()->latest('id')->firstOrFail());
    }

    /** @param  array<string, mixed>  $extra */
    private function transition(ServiceOrder $order, string $to, array $extra = []): TestResponse
    {
        return $this->post($this->panelUrl($this->tenant, "servisler/{$order->uuid}/durum"), ['to' => $to, 'lock_version' => $this->version($order)] + $extra);
    }

    private function version(ServiceOrder $order): int
    {
        return $this->fresh($order)->lock_version;
    }

    private function fresh(ServiceOrder $order): ServiceOrder
    {
        return $this->inTenant($this->tenant, fn () => ServiceOrder::query()->findOrFail($order->id));
    }

    private function owner(): Employee
    {
        $userId = $this->ownerOf($this->tenant)->id;

        return $this->inTenant($this->tenant, fn () => Employee::query()->where('user_id', $userId)->firstOrFail());
    }

    /** @return array{int, int, int} müşteri, araç, servis sayısı */
    private function counts(): array
    {
        return $this->inTenant($this->tenant, fn () => [Customer::query()->count(), Vehicle::query()->count(), ServiceOrder::query()->count()]);
    }

    private function registerVehicle(string $plate, int $km): Vehicle
    {
        $this->post($this->panelUrl($this->tenant, 'musteriler'), ['type' => 'individual', 'first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'phone' => '0532 123 45 67'])
            ->assertSessionHasNoErrors();
        $customer = $this->inTenant($this->tenant, fn () => Customer::query()->sole());
        $this->post($this->panelUrl($this->tenant, 'araclar'), ['owner_mode' => 'existing', 'customer_id' => $customer->id, 'plate' => $plate, 'current_km' => $km])
            ->assertSessionHasNoErrors();

        return $this->inTenant($this->tenant, fn () => Vehicle::query()->sole());
    }
}
