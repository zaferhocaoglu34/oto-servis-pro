<?php

namespace Tests\Feature\Service;

use App\Modules\Appointment\Enums\AppointmentStatus;
use App\Modules\Appointment\Models\Appointment;
use App\Modules\Customer\Support\CustomerService;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Service\Models\LaborDefinition;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Vehicle\Models\Vehicle;
use App\Modules\Vehicle\Support\VehicleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/**
 * Randevu takvimi (kayıtlı araç ve kayıtsız iletişim), servise dönüştürme, iptal / gelmedi ve işçilik tanımları.
 */
class AppointmentAndLaborTest extends TestCase
{
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    private Tenant $tenant;

    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->provisionTenant('randevuoto');
        $this->panelLogin($this->tenant, $this->ownerOf($this->tenant)->email, self::OWNER_PASSWORD);
        $this->vehicle = $this->inTenant($this->tenant, function (): Vehicle {
            $customer = app(CustomerService::class)->create(['type' => 'individual', 'first_name' => 'Randevu', 'last_name' => 'Müşteri', 'phone' => '+905321110002']);

            return app(VehicleService::class)->create($customer, ['plate' => '34RDV01']);
        });
    }

    public function test_appointment_is_converted_to_a_service_once(): void
    {
        $local = Carbon::parse('2026-12-28 09:30', 'Europe/Istanbul');

        $this->post($this->panelUrl($this->tenant, 'randevular'), [
            'plate' => '34 rdv 01', 'starts_at' => $local->format('Y-m-d\TH:i'), 'duration_minutes' => 90, 'requested_work' => 'Yağ bakımı',
        ])->assertSessionHasNoErrors();

        $appointment = $this->inTenant($this->tenant, fn () => Appointment::query()->sole());
        $this->assertSame($this->vehicle->id, $appointment->vehicle_id);
        $this->assertSame($this->vehicle->customer_id, $appointment->customer_id);
        $this->assertSame('2026-12-28 06:30:00', $this->inTenant($this->tenant, fn () => $appointment->starts_at->format('Y-m-d H:i:s')), 'Zaman UTC saklanmalı.');
        $this->assertSame(90, (int) $this->inTenant($this->tenant, fn () => $appointment->starts_at->diffInMinutes($appointment->ends_at)));

        $this->get($this->panelUrl($this->tenant, 'randevular?tarih=2026-12-28'))->assertOk()->assertSee('09:30')->assertSee('34 RDV 01')->assertSee('Servis aç');
        $this->get($this->panelUrl($this->tenant, 'randevular?gorunum=gun&tarih=2026-12-28'))->assertOk()->assertSee('Yağ bakımı');
        $this->get($this->panelUrl($this->tenant, "servisler/yeni?randevu={$appointment->id}"))->assertOk()->assertSee('Randevudan servis açılıyor')->assertSee('Yağ bakımı');

        $intake = ['vehicle_mode' => 'existing', 'vehicle_id' => $this->vehicle->id, 'complaint' => 'Yağ bakımı', 'priority' => 'normal', 'appointment_id' => $appointment->id];
        $this->post($this->panelUrl($this->tenant, 'servisler'), $intake)->assertSessionHasNoErrors();

        [$appointment, $order] = $this->inTenant($this->tenant, fn () => [Appointment::query()->sole(), ServiceOrder::query()->sole()]);
        $this->assertSame(AppointmentStatus::Converted, $appointment->status);
        $this->assertSame($order->id, $appointment->service_order_id);
        $this->assertSame($appointment->id, $order->appointment_id);

        $this->post($this->panelUrl($this->tenant, 'servisler'), $intake + ['confirm_open_service' => '1'])->assertSessionHasErrors('appointment_id');
        $this->get($this->panelUrl($this->tenant, "servisler/yeni?randevu={$appointment->id}"))->assertRedirect();
        $this->put($this->panelUrl($this->tenant, "randevular/{$appointment->id}"), ['plate' => '34RDV01', 'starts_at' => '2026-12-29T10:00', 'duration_minutes' => 60])->assertSessionHasErrors('form');
    }

    public function test_contact_only_appointment_and_status_changes(): void
    {
        $this->post($this->panelUrl($this->tenant, 'randevular'), ['starts_at' => '2026-12-28T11:00', 'duration_minutes' => 60])->assertSessionHasErrors('contact_name');
        $this->post($this->panelUrl($this->tenant, 'randevular'), ['plate' => '06 YOK 99', 'starts_at' => '2026-12-28T11:00', 'duration_minutes' => 60])->assertSessionHasErrors('plate');
        $this->post($this->panelUrl($this->tenant, 'randevular'), [
            'contact_name' => 'Yeni Gelen', 'contact_phone' => '0533 444 55 66', 'starts_at' => '2026-12-28T11:00', 'duration_minutes' => 30,
        ])->assertSessionHasNoErrors();

        $appointment = $this->inTenant($this->tenant, fn () => Appointment::query()->sole());
        $this->assertNull($appointment->vehicle_id);
        $this->assertSame('+905334445566', $appointment->contact_phone);

        $this->put($this->panelUrl($this->tenant, "randevular/{$appointment->id}"), [
            'contact_name' => 'Yeni Gelen', 'starts_at' => '2026-12-28T15:00', 'duration_minutes' => 30,
        ])->assertSessionHasNoErrors();
        $this->assertSame('12:00', $this->inTenant($this->tenant, fn () => Appointment::query()->sole()->starts_at->format('H:i')));

        $this->post($this->panelUrl($this->tenant, "randevular/{$appointment->id}/durum"), ['status' => 'converted'])->assertSessionHasErrors('status');
        $this->post($this->panelUrl($this->tenant, "randevular/{$appointment->id}/durum"), ['status' => 'no_show'])->assertSessionHasNoErrors();
        $this->assertSame(AppointmentStatus::NoShow, $this->inTenant($this->tenant, fn () => Appointment::query()->sole()->status));
        $this->post($this->panelUrl($this->tenant, "randevular/{$appointment->id}/durum"), ['status' => 'cancelled'])->assertSessionHasErrors('form');
    }

    public function test_labor_definitions(): void
    {
        $this->get($this->panelUrl($this->tenant, 'tanimlar/iscilik'))->assertOk();
        $this->post($this->panelUrl($this->tenant, 'tanimlar/iscilik/kategoriler'), ['category_name' => 'Hibrit sistemler'])->assertSessionHasNoErrors();
        $this->post($this->panelUrl($this->tenant, 'tanimlar/iscilik/kategoriler'), ['category_name' => 'Hibrit sistemler'])->assertSessionHasErrors('category_name');

        $this->post($this->panelUrl($this->tenant, 'tanimlar/iscilik'), ['code' => 'elk-01', 'name' => 'Akü değişimi', 'standard_hours' => '0.5'])->assertSessionHasNoErrors();
        $this->post($this->panelUrl($this->tenant, 'tanimlar/iscilik'), ['code' => 'ELK-01', 'name' => 'Başka'])->assertSessionHasErrors('code');
        $this->post($this->panelUrl($this->tenant, 'tanimlar/iscilik'), ['code' => 'boş luk', 'name' => 'X'])->assertSessionHasErrors('code');

        $definition = $this->inTenant($this->tenant, fn () => LaborDefinition::query()->where('code', 'ELK-01')->sole());
        $this->assertSame('0.00', $definition->unit_price);
        $this->assertSame('20.00', $definition->vat_rate);

        $this->put($this->panelUrl($this->tenant, "tanimlar/iscilik/{$definition->id}"), ['name' => 'Akü değişimi ve test', 'standard_hours' => '0.75'])->assertSessionHasNoErrors();
        $this->post($this->panelUrl($this->tenant, "tanimlar/iscilik/{$definition->id}/durum"))->assertSessionHasNoErrors();
        $definition = $this->inTenant($this->tenant, fn () => LaborDefinition::query()->findOrFail($definition->id));
        $this->assertSame('Akü değişimi ve test', $definition->name);
        $this->assertFalse($definition->is_active);

        // Pasif işçilik servis satırında seçilemez.
        $this->post($this->panelUrl($this->tenant, 'servisler'), ['vehicle_mode' => 'existing', 'vehicle_id' => $this->vehicle->id, 'complaint' => 'Akü', 'priority' => 'normal'])->assertSessionHasNoErrors();
        $order = $this->inTenant($this->tenant, fn () => ServiceOrder::query()->sole());
        $this->post($this->panelUrl($this->tenant, "servisler/{$order->uuid}/satirlar"), ['line_type' => 'labor', 'labor_definition_id' => $definition->id, 'quantity' => '1'])->assertSessionHasErrors('labor_definition_id');
    }
}
