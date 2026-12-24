<?php

namespace Tests\Feature\Provisioning;

use App\Modules\Platform\Enums\MigrationStatus;
use App\Modules\Platform\Enums\RegistrationStatus;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\DatabaseServer;
use App\Modules\Platform\Models\RegistrationRequest;
use App\Modules\Platform\Models\TenantDatabaseConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithTenantDatabases;
use Tests\TestCase;

class ProvisioningCommandsTest extends TestCase
{
    use InteractsWithTenantDatabases;
    use RefreshDatabase;

    public function test_bulk_migrate_continues_past_broken_tenant_and_reports_it(): void
    {
        $ok1 = $this->createTenantWithDatabase('BM0001');
        $broken = $this->createTenantWithDatabase('BM0002');
        $ok2 = $this->createTenantWithDatabase('BM0003');
        $pending = $this->createTenantWithDatabase('BM0004');
        $pending->forceFill(['status' => TenantStatus::Provisioning])->save();

        // Bozuk işletme: veritabanı sunucuda yok.
        $this->tenantAdminConnection()->statement('DROP DATABASE `'.$this->tenantDatabaseName($broken).'`');

        $this->artisan('tenant:migrate', ['--all' => true, '--chunk' => 1])
            ->expectsOutputToContain('BM0001: 10 migration uygulandı.')
            ->expectsOutputToContain('BM0002: migration başarısız.')
            ->expectsOutputToContain('BM0003: 10 migration uygulandı.')
            ->expectsOutputToContain('İşlenen: 3, başarısız: 1')
            ->expectsOutputToContain('Başarısız işletmeler: BM0002')
            ->assertFailed();

        $status = fn ($tenant) => TenantDatabaseConnection::query()->where('tenant_id', $tenant->id)->value('migration_status');
        $this->assertSame(MigrationStatus::UpToDate, $status($ok1));
        $this->assertSame(MigrationStatus::UpToDate, $status($ok2));
        $this->assertSame(MigrationStatus::Failed, $status($broken));
        // Kurulumu süren işletmeye toplu migration dokunmaz.
        $this->assertSame(MigrationStatus::Pending, $status($pending));
    }

    public function test_migrate_requires_codes_or_all_but_not_both(): void
    {
        $this->artisan('tenant:migrate')->assertExitCode(2);
        $this->artisan('tenant:migrate', ['tenants' => ['X'], '--all' => true])->assertExitCode(2);
    }

    public function test_add_database_server_tests_connection_and_stores_encrypted_password(): void
    {
        putenv('OSP_TEST_PROVISIONER_PASSWORD='.config('database.connections.master.password'));

        $this->artisan('platform:add-database-server', [
            'name' => 'db-01',
            '--host' => config('database.connections.master.host'),
            '--port' => config('database.connections.master.port'),
            '--username' => config('database.connections.master.username'),
            '--password-env' => 'OSP_TEST_PROVISIONER_PASSWORD',
            '--max-tenants' => 300,
        ])->expectsOutputToContain('Sunucu eklendi: db-01')->assertSuccessful();

        $server = DatabaseServer::query()->where('name', 'db-01')->sole();
        $this->assertSame(300, $server->max_tenants);
        $this->assertSame((string) config('database.connections.master.password'), $server->provisioner_password);
        $this->assertNotSame($server->provisioner_password, $server->getRawOriginal('provisioner_password'));

        $audit = AuditLog::query()->where('event', 'database_server.created')->sole();
        $this->assertArrayNotHasKey('provisioner_password', $audit->properties);

        putenv('OSP_TEST_PROVISIONER_PASSWORD');
    }

    public function test_add_database_server_rejects_unreachable_server_without_leaking_password(): void
    {
        putenv('OSP_TEST_PROVISIONER_PASSWORD=yanlis-ve-gizli');

        $this->artisan('platform:add-database-server', [
            'name' => 'db-02',
            '--host' => config('database.connections.master.host'),
            '--port' => config('database.connections.master.port'),
            '--username' => config('database.connections.master.username'),
            '--password-env' => 'OSP_TEST_PROVISIONER_PASSWORD',
        ])->expectsOutputToContain('Sunucuya bağlanılamadı')
            ->doesntExpectOutputToContain('yanlis-ve-gizli')
            ->assertFailed();

        $this->assertSame(0, DatabaseServer::query()->count());
        putenv('OSP_TEST_PROVISIONER_PASSWORD');
    }

    public function test_expire_command_closes_stale_unverified_requests_only(): void
    {
        $make = fn (string $subdomain, RegistrationStatus $status, $expiresAt) => RegistrationRequest::query()->create([
            'business_name' => 'X', 'business_type' => 'auto_service', 'contact_name' => 'Y',
            'email' => "{$subdomain}@example.test", 'phone' => '+905551112233', 'requested_subdomain' => $subdomain,
            'terms_accepted_at' => now(), 'kvkk_acknowledged_at' => now(), 'status' => $status,
            'ip_address' => '127.0.0.1', 'expires_at' => $expiresAt,
        ]);

        $stale = $make('eski', RegistrationStatus::PendingVerification, now()->subMinute());
        $fresh = $make('yeni', RegistrationStatus::PendingVerification, now()->addHour());
        $provisioning = $make('kuruluyor', RegistrationStatus::Provisioning, now()->subMinute());

        $this->artisan('platform:expire-registrations')->expectsOutputToContain('1 kayıt talebinin süresi doldu.')->assertSuccessful();

        $this->assertSame(RegistrationStatus::Expired, $stale->fresh()->status);
        $this->assertSame(RegistrationStatus::PendingVerification, $fresh->fresh()->status);
        $this->assertSame(RegistrationStatus::Provisioning, $provisioning->fresh()->status);
    }
}
