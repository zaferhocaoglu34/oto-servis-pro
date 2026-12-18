<?php

namespace Tests\Feature\Provisioning;

use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Provisioning\Jobs\ProvisionTenantJob;
use App\Modules\Provisioning\Mail\TenantReadyMail;
use App\Modules\Provisioning\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

class AdminTenantScreensTest extends TestCase
{
    use InteractsWithProvisioning;
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function formData(array $overrides = []): array
    {
        return array_merge([
            'legal_name' => 'Kartal Otomotiv San. Tic. Ltd. Şti.',
            'display_name' => 'Kartal Oto',
            'business_type' => 'auto_service',
            'subdomain' => 'KartalOto',
            'email' => 'info@kartal.example.test',
            'phone' => '0555 111 22 33',
            'tax_number' => '1234567890',
            'owner_name' => 'Mehmet Kartal',
            'owner_email' => 'Mehmet@Kartal.example.test',
            'plan_code' => 'baslangic',
            'billing_cycle' => 'monthly',
        ], $overrides);
    }

    public function test_tenant_screens_require_admin_session(): void
    {
        $this->get($this->adminUrl('isletmeler'))->assertRedirect($this->adminUrl('login'));
        $this->post($this->adminUrl('isletmeler'), $this->formData())->assertRedirect($this->adminUrl('login'));
        $this->get($this->adminUrl('kayit-talepleri'))->assertRedirect($this->adminUrl('login'));

        // İşletme alt alan adında admin ekranları yoktur.
        $this->get('http://firma.'.config('platform.domain').'/isletmeler')->assertNotFound();
    }

    public function test_admin_creates_tenant_and_sees_provisioning_steps(): void
    {
        Queue::fake();
        $this->addProvisioningServer();
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin, 'admin')->get($this->adminUrl('isletmeler/yeni'))
            ->assertOk()->assertSee('Alt alan adı')->assertSee('Başlangıç');

        $response = $this->actingAs($admin, 'admin')->post($this->adminUrl('isletmeler'), $this->formData());

        $tenant = Tenant::query()->sole();
        $response->assertRedirect($this->adminUrl('isletmeler/'.$tenant->uuid));
        $this->assertSame('kartaloto', $tenant->subdomain);
        $this->assertSame($admin->id, $tenant->created_by_admin_id);
        Queue::assertPushed(ProvisionTenantJob::class);

        $audit = AuditLog::query()->where('event', 'tenant.provisioning_started')->sole();
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertSame('platform_admin', $audit->actor_type->value);

        $this->actingAs($admin, 'admin')->get($this->adminUrl('isletmeler/'.$tenant->uuid))
            ->assertOk()
            ->assertSee('Kurulum adımları')
            ->assertSee('Veritabanı ve kullanıcı')
            ->assertSee('Kaldığı yerden devam et');

        $this->actingAs($admin, 'admin')->get($this->adminUrl('isletmeler?q=kartal'))->assertOk()->assertSee($tenant->code);
        $this->actingAs($admin, 'admin')->get($this->adminUrl('isletmeler?q=yok-boyle'))->assertOk()->assertDontSee($tenant->code);
    }

    public function test_store_validates_subdomain_rules(): void
    {
        Queue::fake();
        $this->addProvisioningServer();
        $admin = $this->makeSuperAdmin();

        foreach (['admin', 'ab', '-firma', 'firma--x', 'fır ma'] as $bad) {
            $this->actingAs($admin, 'admin')->post($this->adminUrl('isletmeler'), $this->formData(['subdomain' => $bad]))
                ->assertSessionHasErrors('subdomain');
        }

        $this->assertSame(0, Tenant::query()->count());
    }

    public function test_store_reports_missing_database_server(): void
    {
        Queue::fake();
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin, 'admin')->post($this->adminUrl('isletmeler'), $this->formData())
            ->assertSessionHasErrors(['subdomain' => 'Yeni işletme kabul eden uygun bir veritabanı sunucusu yok. platform:add-database-server ile sunucu ekleyin.']);
    }

    public function test_resume_and_resend_invitation_are_audited(): void
    {
        Mail::fake();
        $this->addProvisioningServer();
        $admin = $this->makeSuperAdmin();

        $tenant = app(TenantProvisioner::class)->start($this->provisioningRequest(['subdomain' => 'davetli']));
        $this->assertSame(TenantStatus::Active, $tenant->fresh()->status);

        // Aktif işletmede devam ettirme reddedilir.
        $this->actingAs($admin, 'admin')->post($this->adminUrl("isletmeler/{$tenant->uuid}/kuruluma-devam"))
            ->assertSessionHasErrors('tenant');

        $this->actingAs($admin, 'admin')->post($this->adminUrl("isletmeler/{$tenant->uuid}/daveti-yeniden-gonder"))
            ->assertRedirect($this->adminUrl("isletmeler/{$tenant->uuid}"));
        Mail::assertSent(TenantReadyMail::class, 2);
        $this->assertTrue(AuditLog::query()->where('event', 'tenant.owner_invitation_resent')->where('actor_id', $admin->id)->exists());

        Queue::fake();
        $tenant->forceFill(['status' => TenantStatus::ProvisionFailed])->save();
        $this->actingAs($admin, 'admin')->post($this->adminUrl("isletmeler/{$tenant->uuid}/kuruluma-devam"))
            ->assertRedirect($this->adminUrl("isletmeler/{$tenant->uuid}"));
        Queue::assertPushed(ProvisionTenantJob::class);
        $this->assertTrue(AuditLog::query()->where('event', 'tenant.provisioning_resumed')->where('actor_id', $admin->id)->exists());
    }

    public function test_registration_requests_list(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin, 'admin')->get($this->adminUrl('kayit-talepleri'))
            ->assertOk()->assertSee('Kayıt talebi yok.')->assertSee('kayıt formu şu anda kapalı', false);
    }
}
