<?php

namespace Tests\Feature\Tenancy;

use App\Modules\Platform\Enums\MigrationStatus;
use App\Modules\Platform\Models\TenantDatabaseConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithTenantDatabases;
use Tests\TestCase;

class TenantMigrateCommandTest extends TestCase
{
    use InteractsWithTenantDatabases;
    use RefreshDatabase;

    public function test_command_migrates_given_tenants_and_reports_unknown_codes(): void
    {
        $tenant = $this->createTenantWithDatabase('CM0001');

        $this->artisan('tenant:migrate', ['tenants' => ['CM0001']])
            ->expectsOutputToContain('CM0001: 10 migration uygulandı.')
            ->assertSuccessful();

        $this->assertSame(
            MigrationStatus::UpToDate,
            TenantDatabaseConnection::query()->where('tenant_id', $tenant->id)->value('migration_status'),
        );

        $this->artisan('tenant:migrate', ['tenants' => ['CM0001', 'YOK999']])
            ->expectsOutputToContain('CM0001: şema güncel')
            ->expectsOutputToContain('İşletme bulunamadı: YOK999')
            ->assertFailed();
    }

    public function test_reset_command_is_refused_in_production(): void
    {
        $this->createTenantWithDatabase('CM0002', migrate: true);
        $this->app['env'] = 'production';

        $this->artisan('tenant:reset', ['tenant' => 'CM0002', '--force' => true])
            ->expectsOutputToContain('canlı ortamda çalıştırılamaz')
            ->assertFailed();
    }
}
