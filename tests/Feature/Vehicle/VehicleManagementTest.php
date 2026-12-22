<?php

namespace Tests\Feature\Vehicle;

use App\Modules\Core\Models\ActivityLog;
use App\Modules\Customer\Models\Customer;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Vehicle\Models\Vehicle;
use App\Modules\Vehicle\Models\VehicleBrand;
use App\Modules\Vehicle\Models\VehicleKmLog;
use App\Modules\Vehicle\Models\VehicleModel;
use App\Modules\Vehicle\Models\VehicleOwnership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/**
 * Araç kartı: plaka kuralları, mükerrer plaka, hızlı müşteri, model ekleme, kilometre, sahiplik devri, silme.
 */
class VehicleManagementTest extends TestCase
{
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    private Tenant $tenant;

    private Customer $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->provisionTenant('aracoto');
        $this->panelLogin($this->tenant, $this->ownerOf($this->tenant)->email, self::OWNER_PASSWORD);
        $this->owner = $this->customer('Ayşe', 'Yılmaz', '0532 123 45 67');
    }

    public function test_vehicle_is_registered_with_normalized_plate_model_ownership_and_km(): void
    {
        $brand = $this->brand('Renault');

        $this->post($this->panelUrl($this->tenant, 'araclar'), [
            'owner_mode' => 'existing', 'customer_id' => $this->owner->id,
            'plate' => '34 abc 123', 'brand_id' => $brand->id, 'model_name' => '  Clio  ', 'model_year' => 2019,
            'vin' => 'vf1rjb00x61234567', 'fuel_type' => 'diesel', 'transmission' => 'manual', 'current_km' => 85000,
        ])->assertSessionHasNoErrors();

        $vehicle = $this->inTenant($this->tenant, fn () => Vehicle::query()->with('vehicleModel')->sole());
        $this->assertSame('34ABC123', $vehicle->plate);
        $this->assertSame('VF1RJB00X61234567', $vehicle->vin);
        $this->assertSame('Clio', $vehicle->vehicleModel?->name);
        $this->assertSame(85000, $vehicle->current_km);
        $this->assertSame(1, $this->inTenant($this->tenant, fn () => VehicleKmLog::query()->count()));
        $this->assertSame(1, $this->inTenant($this->tenant, fn () => VehicleOwnership::query()->whereNull('ended_at')->where('customer_id', $this->owner->id)->count()));
        $this->assertSame(VehicleBrand::SOURCE_TENANT, $this->inTenant($this->tenant, fn () => VehicleModel::query()->sole()->source));

        $this->get($this->panelUrl($this->tenant, "araclar/{$vehicle->uuid}"))->assertOk()->assertSee('34 ABC 123')->assertSee('Renault Clio 2019')->assertSee('85.000 km');

        // Aynı model ikinci araçta yeniden oluşturulmaz.
        $this->post($this->panelUrl($this->tenant, 'araclar'), [
            'owner_mode' => 'existing', 'customer_id' => $this->owner->id, 'plate' => '34 ABD 124', 'brand_id' => $brand->id, 'model_name' => 'Clio',
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->inTenant($this->tenant, fn () => VehicleModel::query()->count()));
    }

    public function test_duplicate_plate_is_blocked_whatever_the_spelling(): void
    {
        $this->post($this->panelUrl($this->tenant, 'araclar'), ['owner_mode' => 'existing', 'customer_id' => $this->owner->id, 'plate' => '06 AB 1234'])
            ->assertSessionHasNoErrors();

        foreach (['06AB1234', '06-ab-1234', ' 06 ab 1234 '] as $spelling) {
            $response = $this->post($this->panelUrl($this->tenant, 'araclar'), ['owner_mode' => 'existing', 'customer_id' => $this->owner->id, 'plate' => $spelling]);
            $response->assertSessionHasErrors('plate');
            $this->assertStringContainsString($this->owner->customer_no, session('errors')->first('plate'));
        }

        $this->assertSame(1, $this->inTenant($this->tenant, fn () => Vehicle::query()->count()));

        // Silinen aracın plakası yeniden kaydedilebilir.
        $vehicle = $this->inTenant($this->tenant, fn () => Vehicle::query()->sole());
        $this->delete($this->panelUrl($this->tenant, "araclar/{$vehicle->uuid}"))->assertRedirect();
        $this->post($this->panelUrl($this->tenant, 'araclar'), ['owner_mode' => 'existing', 'customer_id' => $this->owner->id, 'plate' => '06AB1234'])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, $this->inTenant($this->tenant, fn () => Vehicle::withTrashed()->count()));
    }

    public function test_turkish_plate_rule_and_foreign_plate_option(): void
    {
        $this->post($this->panelUrl($this->tenant, 'araclar'), ['owner_mode' => 'existing', 'customer_id' => $this->owner->id, 'plate' => '99 ZZ 12'])
            ->assertSessionHasErrors('plate');
        $this->post($this->panelUrl($this->tenant, 'araclar'), ['owner_mode' => 'existing', 'customer_id' => $this->owner->id, 'plate' => 'B-MW 1234', 'foreign_plate' => '1'])
            ->assertSessionHasNoErrors();
        $this->post($this->panelUrl($this->tenant, 'araclar'), ['owner_mode' => 'existing', 'customer_id' => $this->owner->id, 'plate' => '34 ABC 12', 'vin' => 'KISA'])
            ->assertSessionHasErrors('vin');
        $this->post($this->panelUrl($this->tenant, 'araclar'), ['owner_mode' => 'existing', 'plate' => '34 ABC 12'])
            ->assertSessionHasErrors('customer_id');

        $this->assertSame('BMW1234', $this->inTenant($this->tenant, fn () => Vehicle::query()->sole()->plate));
    }

    public function test_quick_customer_is_created_with_the_vehicle_or_not_at_all(): void
    {
        $this->post($this->panelUrl($this->tenant, 'araclar'), [
            'owner_mode' => 'new',
            'new_customer' => ['type' => 'individual', 'first_name' => 'Hızlı', 'last_name' => 'Müşteri', 'phone' => '0542 000 00 01'],
            'plate' => '35 HZ 100',
        ])->assertSessionHasNoErrors();

        $vehicle = $this->inTenant($this->tenant, fn () => Vehicle::query()->with('customer')->sole());
        $this->assertSame('Hızlı Müşteri', $vehicle->customer?->display_name);
        $this->assertSame('M-000002', $vehicle->customer?->customer_no);

        // Plaka mükerrer: yeni müşteri de yazılmaz (aynı transaction).
        $this->post($this->panelUrl($this->tenant, 'araclar'), [
            'owner_mode' => 'new',
            'new_customer' => ['type' => 'individual', 'first_name' => 'Yazılmamalı', 'last_name' => 'Kişi', 'phone' => '0542 000 00 02'],
            'plate' => '35HZ100',
        ])->assertSessionHasErrors('plate');
        $this->assertFalse($this->inTenant($this->tenant, fn () => Customer::query()->where('first_name', 'Yazılmamalı')->exists()));

        $this->post($this->panelUrl($this->tenant, 'araclar'), ['owner_mode' => 'new', 'new_customer' => ['type' => 'individual'], 'plate' => '35 HZ 101'])
            ->assertSessionHasErrors(['new_customer.first_name', 'new_customer.phone']);
    }

    public function test_lower_km_needs_confirmation_and_is_flagged(): void
    {
        $vehicle = $this->vehicle('34 KM 100', ['current_km' => 120000]);
        $payload = ['plate' => '34 KM 100', 'current_km' => 95000];

        $this->put($this->panelUrl($this->tenant, "araclar/{$vehicle->uuid}"), $payload)->assertSessionHasErrors('current_km');
        $this->assertSame(120000, $this->inTenant($this->tenant, fn () => $vehicle->fresh()?->current_km));

        $this->put($this->panelUrl($this->tenant, "araclar/{$vehicle->uuid}"), $payload + ['confirm_km_rollback' => '1'])->assertSessionHasNoErrors();
        $logs = $this->inTenant($this->tenant, fn () => VehicleKmLog::query()->orderBy('id')->get());
        $this->assertSame([120000, 95000], $logs->pluck('km')->all());
        $this->assertSame([false, true], $logs->pluck('is_rollback_warning')->all());

        $this->put($this->panelUrl($this->tenant, "araclar/{$vehicle->uuid}"), ['plate' => '34 KM 100', 'current_km' => 96000])->assertSessionHasNoErrors();
        $this->get($this->panelUrl($this->tenant, "araclar/{$vehicle->uuid}"))->assertSee('Geri km');

        $updated = $this->inTenant($this->tenant, fn () => ActivityLog::query()->where('event', 'vehicle.updated')->latest('id')->first());
        $this->assertSame(['current_km' => 96000], $updated?->new_values);
    }

    public function test_ownership_transfer_keeps_history(): void
    {
        $vehicle = $this->vehicle('34 DV 500');
        $buyer = $this->customer('Yeni', 'Sahip', '0505 444 55 66');

        $this->post($this->panelUrl($this->tenant, "araclar/{$vehicle->uuid}/devret"), ['customer_id' => $this->owner->id])
            ->assertSessionHasErrors('customer_id');
        $this->post($this->panelUrl($this->tenant, "araclar/{$vehicle->uuid}/devret"), ['customer_id' => $buyer->id, 'note' => 'Satış'])
            ->assertSessionHasNoErrors();

        $ownerships = $this->inTenant($this->tenant, fn () => VehicleOwnership::query()->orderBy('id')->get());
        $this->assertCount(2, $ownerships);
        $this->assertNotNull($ownerships[0]->getRawOriginal('ended_at'));
        $this->assertNull($ownerships[1]->getRawOriginal('ended_at'));
        $this->assertSame($buyer->id, $ownerships[1]->customer_id);
        $this->assertSame($buyer->id, $this->inTenant($this->tenant, fn () => $vehicle->fresh()?->customer_id));
        $this->assertTrue($this->inTenant($this->tenant, fn () => ActivityLog::query()->where('event', 'vehicle.transferred')->exists()));

        $this->get($this->panelUrl($this->tenant, "araclar/{$vehicle->uuid}"))->assertOk()->assertSee('Ayşe Yılmaz')->assertSee('Yeni Sahip')->assertSee('Satış');
        $this->get($this->panelUrl($this->tenant, "musteriler/{$buyer->uuid}"))->assertSee('34 DV 500');
    }

    public function test_brand_and_model_definitions(): void
    {
        $this->get($this->panelUrl($this->tenant, 'tanimlar/markalar'))->assertOk()->assertSee('Renault');

        $this->post($this->panelUrl($this->tenant, 'tanimlar/markalar'), ['name' => 'Anadol'])->assertSessionHasNoErrors();
        // Platform listesindeki marka ve büyük-küçük harf farkı mükerrer sayılır.
        $this->post($this->panelUrl($this->tenant, 'tanimlar/markalar'), ['name' => 'anadol'])->assertSessionHasErrors('name');
        $this->post($this->panelUrl($this->tenant, 'tanimlar/markalar'), ['name' => 'Togg'])->assertSessionHasErrors('name');

        $custom = $this->brand('Anadol');
        $this->assertSame(VehicleBrand::SOURCE_TENANT, $custom->source);
        $this->post($this->panelUrl($this->tenant, "tanimlar/markalar/{$custom->id}/modeller"), ['model_name' => 'T10X'])->assertSessionHasNoErrors();
        $model = $this->inTenant($this->tenant, fn () => VehicleModel::query()->where('brand_id', $custom->id)->sole());

        $this->post($this->panelUrl($this->tenant, "tanimlar/markalar/{$custom->id}/modeller/{$model->id}/durum"))->assertSessionHasNoErrors();
        $this->assertFalse($this->inTenant($this->tenant, fn () => $model->fresh()?->is_active));

        $other = $this->brand('Fiat');
        $this->post($this->panelUrl($this->tenant, "tanimlar/markalar/{$other->id}/modeller/{$model->id}/durum"))->assertNotFound();

        $this->post($this->panelUrl($this->tenant, "tanimlar/markalar/{$custom->id}/durum"))->assertSessionHasNoErrors();
        $this->get($this->panelUrl($this->tenant, 'araclar/yeni'))->assertOk()->assertDontSee('>Anadol</option>', false);
    }

    public function test_staff_without_vehicle_permission_can_only_view(): void
    {
        $vehicle = $this->vehicle('34 TK 321');
        $this->post($this->panelUrl($this->tenant, 'cikis'));

        $accountant = $this->addStaff($this->tenant, 'muhasebe@aracoto.example.test', ['muhasebe']);
        $this->panelLogin($this->tenant, $accountant->email, self::STAFF_PASSWORD);

        $this->get($this->panelUrl($this->tenant, 'araclar'))->assertOk()->assertSee('34 TK 321')->assertDontSee('Yeni araç');
        $this->get($this->panelUrl($this->tenant, "araclar/{$vehicle->uuid}"))->assertOk()->assertDontSee('Sahibini değiştir');
        $this->get($this->panelUrl($this->tenant, 'araclar/yeni'))->assertForbidden();
        $this->post($this->panelUrl($this->tenant, "araclar/{$vehicle->uuid}/devret"), ['customer_id' => $this->owner->id])->assertForbidden();
        $this->delete($this->panelUrl($this->tenant, "araclar/{$vehicle->uuid}"))->assertForbidden();
        $this->get($this->panelUrl($this->tenant, 'tanimlar/markalar'))->assertForbidden();
    }

    private function customer(string $first, string $last, string $phone): Customer
    {
        $this->post($this->panelUrl($this->tenant, 'musteriler'), [
            'type' => 'individual', 'first_name' => $first, 'last_name' => $last, 'phone' => $phone,
        ])->assertSessionHasNoErrors();

        return $this->inTenant($this->tenant, fn () => Customer::query()->where('first_name', $first)->sole());
    }

    /** @param  array<string, mixed>  $extra */
    private function vehicle(string $plate, array $extra = []): Vehicle
    {
        $this->post($this->panelUrl($this->tenant, 'araclar'), ['owner_mode' => 'existing', 'customer_id' => $this->owner->id, 'plate' => $plate] + $extra)
            ->assertSessionHasNoErrors();

        return $this->inTenant($this->tenant, fn () => Vehicle::query()->latest('id')->firstOrFail());
    }

    private function brand(string $name): VehicleBrand
    {
        return $this->inTenant($this->tenant, fn () => VehicleBrand::query()->where('name', $name)->sole());
    }
}
