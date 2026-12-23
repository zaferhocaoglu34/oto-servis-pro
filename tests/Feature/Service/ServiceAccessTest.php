<?php

namespace Tests\Feature\Service;

use App\Modules\Core\Enums\SettingType;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Support\CustomerService;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Models\User;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Models\ServiceOrderItem;
use App\Modules\Vehicle\Models\Vehicle;
use App\Modules\Vehicle\Support\VehicleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/**
 * Servis yetkileri: teknisyen yalnız satırına atandığı servisi görür ve yalnız atölye durumlarına geçirir;
 * şubeye bağlı personel yalnız kendi şubesinin servislerini görür; görüntüleme yetkisi değişiklik izni vermez.
 */
class ServiceAccessTest extends TestCase
{
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    private Tenant $tenant;

    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->provisionTenant('yetkioto');
        $this->inTenant($this->tenant, fn () => app(TenantSettings::class)->set(TenantSettings::TECHNICIAN_LOGIN, true, SettingType::Boolean, null));
        $this->loginOwner();

        $this->vehicle = $this->inTenant($this->tenant, function (): Vehicle {
            $customer = app(CustomerService::class)->create(['type' => 'individual', 'first_name' => 'Ali', 'last_name' => 'Kaya', 'phone' => '+905321110000']);

            return app(VehicleService::class)->create($customer, ['plate' => '34YTK01']);
        });
    }

    public function test_technician_sees_and_works_only_on_assigned_services(): void
    {
        $technician = $this->addStaff($this->tenant, 'usta@yetkioto.example.test', ['teknisyen'], technician: true);
        $techId = $this->employeeId($technician);

        $assigned = $this->openService();
        $other = $this->openService();
        $this->post($this->panelUrl($this->tenant, "servisler/{$assigned->uuid}/satirlar"), ['line_type' => 'labor', 'description' => 'Fren', 'quantity' => '1', 'technician_id' => $techId])->assertSessionHasNoErrors();
        $this->post($this->panelUrl($this->tenant, "servisler/{$assigned->uuid}/satirlar"), ['line_type' => 'labor', 'description' => 'Danışman satırı', 'quantity' => '1'])->assertSessionHasNoErrors();
        $ownerLine = $this->inTenant($this->tenant, fn () => ServiceOrderItem::query()->where('description', 'Danışman satırı')->sole());

        $this->logout();
        $this->panelLogin($this->tenant, $technician->email, self::STAFF_PASSWORD);

        $this->get($this->panelUrl($this->tenant, 'servisler?gorunum=tablo'))->assertOk()->assertSee($assigned->tracking_no)->assertDontSee($other->tracking_no);
        $this->get($this->panelUrl($this->tenant, "servisler/{$assigned->uuid}"))->assertOk()->assertDontSee('Servisi iptal et')->assertDontSee('+ Yeni servis');
        $this->get($this->panelUrl($this->tenant, "servisler/{$other->uuid}"))->assertNotFound();
        $this->get($this->panelUrl($this->tenant, "servisler/{$other->uuid}/yazdir"))->assertNotFound();
        $this->post($this->panelUrl($this->tenant, "servisler/{$other->uuid}/durum"), ['to' => 'diagnosing', 'lock_version' => 0])->assertNotFound();
        $this->getJson($this->panelUrl($this->tenant, 'ara?q='.$other->tracking_no))->assertOk()->assertJsonCount(0, 'services');

        // Danışman işleri yasak
        $this->get($this->panelUrl($this->tenant, 'servisler/yeni'))->assertForbidden();
        $this->post($this->panelUrl($this->tenant, 'servisler'), [])->assertForbidden();
        $this->put($this->panelUrl($this->tenant, "servisler/{$assigned->uuid}"), ['complaint' => 'x', 'priority' => 'normal', 'lock_version' => 0])->assertForbidden();
        $this->post($this->panelUrl($this->tenant, "servisler/{$assigned->uuid}/onay"), ['description' => 'x', 'channel' => 'phone', 'lock_version' => 0])->assertForbidden();
        $this->post($this->panelUrl($this->tenant, "servisler/{$assigned->uuid}/satirlar/{$ownerLine->id}/ata"), ['technician_id' => $techId])->assertForbidden();
        $this->get($this->panelUrl($this->tenant, 'tanimlar/iscilik'))->assertForbidden();

        // Atölye durumlarına geçebilir, iptal / teslim / müşteri onayına geçemez.
        $this->post($this->panelUrl($this->tenant, "servisler/{$assigned->uuid}/durum"), ['to' => 'cancelled', 'reason' => 'x', 'lock_version' => $this->version($assigned)])->assertSessionHasErrors('service');
        $this->post($this->panelUrl($this->tenant, "servisler/{$assigned->uuid}/durum"), ['to' => 'diagnosing', 'lock_version' => $this->version($assigned)])->assertSessionHasNoErrors();
        $this->post($this->panelUrl($this->tenant, "servisler/{$assigned->uuid}/tespit"), ['diagnosis' => 'Balata bitmiş'])->assertSessionHasNoErrors();

        // Eklediği satır kendisine atanır; danışmanın satırını değiştiremez.
        $this->post($this->panelUrl($this->tenant, "servisler/{$assigned->uuid}/satirlar"), ['line_type' => 'part', 'description' => 'Balata', 'quantity' => '1', 'technician_id' => null])->assertSessionHasNoErrors();
        $this->assertSame($techId, $this->inTenant($this->tenant, fn () => ServiceOrderItem::query()->where('description', 'Balata')->sole()->technician_id));
        $this->delete($this->panelUrl($this->tenant, "servisler/{$assigned->uuid}/satirlar/{$ownerLine->id}"))->assertSessionHasErrors('line');
        $this->put($this->panelUrl($this->tenant, "servisler/{$assigned->uuid}/satirlar/{$ownerLine->id}"), ['description' => 'Değişti', 'quantity' => '2'])->assertSessionHasErrors('line');

        $this->assertSame(ServiceStatus::Diagnosing, $this->fresh($assigned)->status);
        $this->assertSame('Balata bitmiş', $this->fresh($assigned)->diagnosis);
    }

    public function test_staff_see_only_services_of_their_branches(): void
    {
        $second = $this->inTenant($this->tenant, fn () => Branch::query()->create(['code' => 'SB2', 'name' => 'Anadolu Şubesi', 'is_active' => true]));
        $this->post($this->panelUrl($this->tenant, 'sube-sec'), ['branch_id' => $second->id])->assertSessionHasNoErrors();
        $remote = $this->openService();
        $this->assertSame($second->id, $remote->branch_id);

        $advisor = $this->addStaff($this->tenant, 'danisman@yetkioto.example.test', ['servis_danismani']);
        $this->logout();
        $this->panelLogin($this->tenant, $advisor->email, self::STAFF_PASSWORD);
        $local = $this->openService();
        $this->assertNotSame($second->id, $local->branch_id);

        $this->get($this->panelUrl($this->tenant, 'servisler?gorunum=tablo'))->assertOk()->assertSee($local->tracking_no)->assertDontSee($remote->tracking_no);
        $this->get($this->panelUrl($this->tenant, 'servisler'))->assertOk()->assertDontSee($remote->tracking_no);
        $this->get($this->panelUrl($this->tenant, "servisler/{$remote->uuid}"))->assertNotFound();
        $this->getJson($this->panelUrl($this->tenant, 'ara?q='.$remote->tracking_no))->assertOk()->assertJsonCount(0, 'services');

        $customer = $this->inTenant($this->tenant, fn () => Customer::query()->sole());
        $this->get($this->panelUrl($this->tenant, "musteriler/{$customer->uuid}"))->assertOk()->assertSee($local->tracking_no)->assertDontSee($remote->tracking_no);

        // Sahip her iki şubeyi görür.
        $this->logout();
        $this->loginOwner();
        $this->get($this->panelUrl($this->tenant, 'servisler?gorunum=tablo'))->assertOk()->assertSee($local->tracking_no)->assertSee($remote->tracking_no);
    }

    public function test_view_permission_does_not_allow_changes(): void
    {
        $order = $this->openService();
        $accountant = $this->addStaff($this->tenant, 'muhasebe@yetkioto.example.test', ['muhasebe']);
        $this->logout();
        $this->panelLogin($this->tenant, $accountant->email, self::STAFF_PASSWORD);

        $this->get($this->panelUrl($this->tenant, "servisler/{$order->uuid}"))->assertOk()->assertDontSee('Tespiti kaydet');
        $this->post($this->panelUrl($this->tenant, "servisler/{$order->uuid}/durum"), ['to' => 'diagnosing', 'lock_version' => 0])->assertForbidden();
        $this->post($this->panelUrl($this->tenant, "servisler/{$order->uuid}/satirlar"), ['line_type' => 'part', 'description' => 'x', 'quantity' => '1'])->assertForbidden();
        $this->post($this->panelUrl($this->tenant, "servisler/{$order->uuid}/dosyalar"), [])->assertForbidden();
        $this->get($this->panelUrl($this->tenant, 'servisler/yeni'))->assertForbidden();
        $this->get($this->panelUrl($this->tenant, 'randevular'))->assertForbidden();

        $store = $this->addStaff($this->tenant, 'depo2@yetkioto.example.test', ['depo']);
        $this->logout();
        $this->panelLogin($this->tenant, $store->email, self::STAFF_PASSWORD);
        $this->get($this->panelUrl($this->tenant))->assertOk()->assertSee('Servis');
    }

    private function openService(): ServiceOrder
    {
        $this->post($this->panelUrl($this->tenant, 'servisler'), [
            'vehicle_mode' => 'existing', 'vehicle_id' => $this->vehicle->id, 'complaint' => 'Kontrol', 'priority' => 'normal', 'confirm_open_service' => '1',
        ])->assertSessionHasNoErrors();

        return $this->inTenant($this->tenant, fn () => ServiceOrder::query()->latest('id')->firstOrFail());
    }

    private function version(ServiceOrder $order): int
    {
        return $this->fresh($order)->lock_version;
    }

    private function fresh(ServiceOrder $order): ServiceOrder
    {
        return $this->inTenant($this->tenant, fn () => ServiceOrder::query()->findOrFail($order->id));
    }

    private function employeeId(User $user): int
    {
        return $this->inTenant($this->tenant, fn () => Employee::query()->where('user_id', $user->id)->value('id'));
    }

    private function loginOwner(): void
    {
        $this->panelLogin($this->tenant, $this->ownerOf($this->tenant)->email, self::OWNER_PASSWORD);
    }

    private function logout(): void
    {
        $this->post($this->panelUrl($this->tenant, 'cikis'));
    }
}
