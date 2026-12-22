<?php

namespace Tests\Feature\Customer;

use App\Modules\Accounting\Models\CurrentAccount;
use App\Modules\Core\Enums\SettingType;
use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Support\NationalId;
use App\Modules\Platform\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/**
 * Müşteri kartı: zorunlu alanlar, cari hesap açılışı, mükerrer telefon uyarısı, silme ve KVKK anonimleştirme.
 */
class CustomerManagementTest extends TestCase
{
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->provisionTenant('musterioto');
        $this->panelLogin($this->tenant, $this->ownerOf($this->tenant)->email, self::OWNER_PASSWORD);
    }

    public function test_individual_customer_is_created_with_current_account_in_one_go(): void
    {
        $this->post($this->panelUrl($this->tenant, 'musteriler'), [
            'type' => 'individual',
            'first_name' => 'Ayşe',
            'last_name' => 'Yılmaz',
            'phone' => '0532 123 45 67',
            'national_id' => '10000000146',
            'notification_consent' => '1',
            'kvkk_consent' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();

        [$customer, $account, $raw, $consentAt] = $this->inTenant($this->tenant, fn () => [
            $c = Customer::query()->sole(),
            CurrentAccount::query()->sole(),
            DB::connection('tenant')->table('customers')->value('national_id'),
            $c->kvkk_consent_at,
        ]);

        $this->assertSame('M-000001', $customer->customer_no);
        $this->assertSame('Ayşe Yılmaz', $customer->display_name);
        $this->assertSame('+905321234567', $customer->phone);
        $this->assertSame('10000000146', $customer->national_id);
        $this->assertNotSame('10000000146', $raw, 'TCKN şifresiz saklanmış.');
        $this->assertSame(NationalId::hash('10000000146'), $customer->national_id_hash);
        $this->assertNotNull($consentAt);
        $this->assertTrue($customer->notification_consent);
        $this->assertFalse($customer->marketing_consent);
        $this->assertSame('C-000001', $account->code);
        $this->assertSame($customer->id, $account->customer_id);
        $this->assertSame('Ayşe Yılmaz', $account->name);

        $this->get($this->panelUrl($this->tenant, "musteriler/{$customer->uuid}"))->assertOk()
            ->assertSee('M-000001')->assertSee('*******0146')->assertDontSee('10000000146')->assertSee('C-000001');

        $log = $this->inTenant($this->tenant, fn () => ActivityLog::query()->where('event', 'customer.created')->sole());
        $this->assertStringNotContainsString('Yılmaz', json_encode($log->new_values, JSON_UNESCAPED_UNICODE));
    }

    public function test_required_fields_depend_on_customer_type(): void
    {
        $this->post($this->panelUrl($this->tenant, 'musteriler'), ['type' => 'individual', 'phone' => '0532 123 45 67'])
            ->assertSessionHasErrors(['first_name', 'last_name']);

        $this->post($this->panelUrl($this->tenant, 'musteriler'), ['type' => 'corporate', 'first_name' => 'X'])
            ->assertSessionHasErrors(['company_name', 'phone']);

        $this->post($this->panelUrl($this->tenant, 'musteriler'), [
            'type' => 'individual', 'first_name' => 'A', 'last_name' => 'B', 'phone' => '0532 12', 'national_id' => '12345678901',
        ])->assertSessionHasErrors(['phone', 'national_id']);

        $this->post($this->panelUrl($this->tenant, 'musteriler'), [
            'type' => 'corporate', 'company_name' => 'Kaya Lojistik A.Ş.', 'phone' => '0216 555 44 33',
            'tax_number' => '1234567890', 'tax_office' => 'Kadıköy', 'first_name' => 'yok sayılır',
        ])->assertSessionHasNoErrors();

        $corporate = $this->inTenant($this->tenant, fn () => Customer::query()->sole());
        $this->assertSame('Kaya Lojistik A.Ş.', $corporate->display_name);
        $this->assertNull($corporate->first_name);
        $this->assertSame('1234567890', $corporate->tax_number);
    }

    public function test_same_phone_warns_and_can_be_confirmed(): void
    {
        $first = $this->createCustomer('Ali', 'Demir', '0533 111 22 33');

        $payload = ['type' => 'individual', 'first_name' => 'Veli', 'last_name' => 'Demir', 'phone' => '+90 533 111 22 33'];

        $this->post($this->panelUrl($this->tenant, 'musteriler'), $payload)
            ->assertSessionHasErrors('phone')->assertSessionHas('duplicate_phone', true);
        $this->assertSame(1, $this->inTenant($this->tenant, fn () => Customer::query()->count()));

        $this->post($this->panelUrl($this->tenant, 'musteriler'), $payload + ['confirm_duplicate_phone' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(2, $this->inTenant($this->tenant, fn () => Customer::query()->count()));

        // Kendi numarasını koruyarak güncelleme uyarı vermez.
        $this->put($this->panelUrl($this->tenant, "musteriler/{$first->uuid}"), [
            'type' => 'individual', 'first_name' => 'Ali', 'last_name' => 'Demirci', 'phone' => '05331112233', 'confirm_duplicate_phone' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Ali Demirci', $this->inTenant($this->tenant, fn () => CurrentAccount::query()->where('customer_id', $first->id)->value('name')));
        $updated = $this->inTenant($this->tenant, fn () => ActivityLog::query()->where('event', 'customer.updated')->sole());
        $this->assertSame(['fields' => ['last_name', 'display_name']], $updated->new_values);
    }

    public function test_customer_with_vehicle_cannot_be_deleted_but_can_be_anonymized(): void
    {
        $customer = $this->createCustomer('Mehmet', 'Kaya', '0544 222 33 44', ['national_id' => '10000000146', 'email' => 'mehmet@example.test', 'notes' => 'Özel not']);
        $this->post($this->panelUrl($this->tenant, 'araclar'), [
            'owner_mode' => 'existing', 'customer_id' => $customer->id, 'plate' => '34 KY 1234',
        ])->assertSessionHasNoErrors();

        $this->delete($this->panelUrl($this->tenant, "musteriler/{$customer->uuid}"))->assertSessionHasErrors('customer');

        $this->post($this->panelUrl($this->tenant, "musteriler/{$customer->uuid}/anonimlestir"), ['confirm_no' => 'yanlış'])
            ->assertSessionHasErrors('confirm_no');
        $this->post($this->panelUrl($this->tenant, "musteriler/{$customer->uuid}/anonimlestir"), ['confirm_no' => $customer->customer_no])
            ->assertSessionHasNoErrors();

        $fresh = $this->inTenant($this->tenant, fn () => Customer::query()->findOrFail($customer->id));
        $this->assertTrue($fresh->isAnonymized());
        $this->assertSame('Anonim müşteri '.$customer->customer_no, $fresh->display_name);
        $this->assertNull($fresh->national_id);
        $this->assertNull($fresh->national_id_hash);
        $this->assertNull($fresh->email);
        $this->assertNull($fresh->notes);
        $this->assertSame(1, $this->inTenant($this->tenant, fn () => $fresh->vehicles()->count()));
        $this->assertSame($fresh->display_name, $this->inTenant($this->tenant, fn () => CurrentAccount::query()->where('customer_id', $fresh->id)->value('name')));

        // Günlükte kişisel veri kalmaz.
        $logs = $this->inTenant($this->tenant, fn () => ActivityLog::query()->where('subject_type', $fresh->getMorphClass())->get());
        $dump = $logs->map(fn ($l) => json_encode([$l->old_values, $l->new_values], JSON_UNESCAPED_UNICODE))->join(' ');
        $this->assertStringNotContainsString('Kaya', $dump);
        $this->assertStringNotContainsString('mehmet@example.test', $dump);

        $this->get($this->panelUrl($this->tenant, "musteriler/{$customer->uuid}/duzenle"))->assertRedirect();
        $this->get($this->panelUrl($this->tenant, 'musteriler?q=Mehmet'))->assertOk()->assertDontSee($customer->customer_no);
    }

    public function test_customer_without_vehicle_is_soft_deleted_and_account_closed(): void
    {
        $customer = $this->createCustomer('Silinecek', 'Kişi', '0555 000 11 22');

        $this->delete($this->panelUrl($this->tenant, "musteriler/{$customer->uuid}"))->assertSessionHasNoErrors()
            ->assertRedirect($this->panelUrl($this->tenant, 'musteriler'));

        $this->assertTrue($this->inTenant($this->tenant, fn () => Customer::withTrashed()->findOrFail($customer->id)->trashed()));
        $this->assertFalse($this->inTenant($this->tenant, fn () => CurrentAccount::query()->where('customer_id', $customer->id)->value('is_active')));
        $this->get($this->panelUrl($this->tenant, "musteriler/{$customer->uuid}"))->assertNotFound();
    }

    public function test_permissions_on_customer_screens(): void
    {
        $customer = $this->createCustomer('Yetki', 'Deneme', '0555 999 88 77');
        $this->post($this->panelUrl($this->tenant, 'cikis'));

        // Teknisyen yalnız görüntüler; cari bakiyesini göremez.
        $this->inTenant($this->tenant, fn () => app(TenantSettings::class)->set(TenantSettings::TECHNICIAN_LOGIN, true, SettingType::Boolean, null));
        $tech = $this->addStaff($this->tenant, 'usta@musterioto.example.test', ['teknisyen'], technician: true);
        $this->panelLogin($this->tenant, $tech->email, self::STAFF_PASSWORD);

        $this->get($this->panelUrl($this->tenant, 'musteriler'))->assertOk()->assertDontSee('Yeni müşteri');
        $this->get($this->panelUrl($this->tenant, "musteriler/{$customer->uuid}"))->assertOk()->assertDontSee('Cari hesap')->assertDontSee('Düzenle');
        $this->get($this->panelUrl($this->tenant, 'musteriler/yeni'))->assertForbidden();
        $this->post($this->panelUrl($this->tenant, 'musteriler'), [])->assertForbidden();
        $this->delete($this->panelUrl($this->tenant, "musteriler/{$customer->uuid}"))->assertForbidden();
        $this->post($this->panelUrl($this->tenant, "musteriler/{$customer->uuid}/anonimlestir"), ['confirm_no' => $customer->customer_no])->assertForbidden();
        $this->post($this->panelUrl($this->tenant, 'cikis'));

        // Servis danışmanı açar ve düzenler ama silemez.
        $advisor = $this->addStaff($this->tenant, 'danisman@musterioto.example.test', ['servis_danismani']);
        $this->panelLogin($this->tenant, $advisor->email, self::STAFF_PASSWORD);
        $this->get($this->panelUrl($this->tenant, 'musteriler/yeni'))->assertOk();
        $this->get($this->panelUrl($this->tenant, "musteriler/{$customer->uuid}"))->assertOk()->assertSee('Cari hesap')->assertDontSee('Kişisel verileri sil');
        $this->delete($this->panelUrl($this->tenant, "musteriler/{$customer->uuid}"))->assertForbidden();
    }

    /** @param  array<string, string>  $extra */
    private function createCustomer(string $first, string $last, string $phone, array $extra = []): Customer
    {
        $this->post($this->panelUrl($this->tenant, 'musteriler'), [
            'type' => 'individual', 'first_name' => $first, 'last_name' => $last, 'phone' => $phone, 'confirm_duplicate_phone' => '1',
        ] + $extra)->assertSessionHasNoErrors();

        return $this->inTenant($this->tenant, fn () => Customer::query()->where('first_name', $first)->latest('id')->firstOrFail());
    }
}
