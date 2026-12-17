<?php

namespace Tests\Feature\Tenancy;

use App\Modules\Core\Models\Branch;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Models\TenantDatabaseConnection;
use App\Modules\Tenancy\Exceptions\TenantContextMissing;
use App\Modules\Tenancy\Exceptions\TenantDatabaseNotConfigured;
use App\Modules\Tenancy\Exceptions\TenantNotAccessible;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\InteractsWithTenantDatabases;
use Tests\TestCase;

class TenantContextTest extends TestCase
{
    use InteractsWithTenantDatabases;
    use RefreshDatabase;

    private TenantContext $context;

    protected function setUp(): void
    {
        parent::setUp();

        $this->context = app(TenantContext::class);
    }

    public function test_tenant_models_and_connection_fail_without_context(): void
    {
        $this->assertFalse($this->context->check());

        $this->assertThrows(fn () => Branch::query()->count(), TenantContextMissing::class);
        $this->assertThrows(fn () => DB::connection('tenant')->select('select 1'), TenantContextMissing::class);
    }

    public function test_switching_context_keeps_each_tenants_data_in_its_own_database(): void
    {
        $first = $this->createTenantWithDatabase('TA0001', migrate: true);
        $second = $this->createTenantWithDatabase('TB0001', migrate: true);

        $this->context->run($first, fn () => Branch::query()->create(['code' => 'A1', 'name' => 'A Merkez']));
        $this->context->run($second, function () {
            $this->assertSame(0, Branch::query()->count());
            Branch::query()->create(['code' => 'B1', 'name' => 'B Merkez']);
        });

        $this->context->run($first, function () {
            $this->assertSame(['A1'], Branch::query()->pluck('code')->all());
        });

        $this->assertSame(['B1'], $this->context->run($second, fn () => Branch::query()->pluck('code')->all()));
        $this->assertFalse($this->context->check(), 'run() bittikten sonra bağlam kapanmalı.');
    }

    public function test_tenant_database_user_cannot_read_another_tenants_database(): void
    {
        $first = $this->createTenantWithDatabase(migrate: true);
        $second = $this->createTenantWithDatabase(migrate: true);
        $otherDatabase = $this->tenantDatabaseName($second);

        $this->context->initialize($first);

        $this->assertThrows(
            fn () => DB::connection('tenant')->select("select * from `{$otherDatabase}`.branches"),
            QueryException::class,
        );
        $this->assertThrows(
            fn () => DB::connection('tenant')->select('select * from oto_servis_master_test.tenants'),
            QueryException::class,
        );
    }

    public function test_tenant_database_user_cannot_change_schema_or_ledger_triggers(): void
    {
        $tenant = $this->createTenantWithDatabase(migrate: true);

        $this->context->initialize($tenant);

        $this->assertThrows(fn () => DB::connection('tenant')->statement('DROP TABLE units'), QueryException::class);
        $this->assertThrows(fn () => DB::connection('tenant')->statement('DROP TRIGGER stock_movements_block_delete'), QueryException::class);
        $this->assertThrows(fn () => DB::connection('tenant')->statement('ALTER TABLE branches ADD COLUMN x INT'), QueryException::class);
    }

    public function test_end_disconnects_and_blocks_further_access(): void
    {
        $tenant = $this->createTenantWithDatabase(migrate: true);

        $this->context->initialize($tenant);
        $this->assertSame(0, Branch::query()->count());

        $this->context->end();

        $this->assertNull(config('database.connections.tenant.database'));
        $this->assertThrows(fn () => Branch::query()->count(), TenantContextMissing::class);
    }

    public function test_run_restores_the_previous_context(): void
    {
        $first = $this->createTenantWithDatabase(migrate: true);
        $second = $this->createTenantWithDatabase(migrate: true);

        $this->context->initialize($first);
        $this->context->run($second, fn () => $this->assertTrue($this->context->tenant()->is($second)));

        $this->assertTrue($this->context->tenant()->is($first));
        $this->assertSame($this->tenantDatabaseName($first), DB::connection('tenant')->getDatabaseName());
    }

    public function test_purged_tenant_or_tenant_without_database_cannot_be_opened(): void
    {
        $purged = $this->createTenantWithDatabase();
        $purged->forceFill(['status' => TenantStatus::Purged])->save();

        $this->assertThrows(fn () => $this->context->initialize($purged), TenantNotAccessible::class);

        $withoutDatabase = $this->createTenantWithDatabase();
        TenantDatabaseConnection::query()->where('tenant_id', $withoutDatabase->id)->delete();

        $this->assertThrows(fn () => $this->context->initialize($withoutDatabase), TenantDatabaseNotConfigured::class);
        $this->assertFalse($this->context->check());
    }

    public function test_file_disk_and_permission_cache_are_separated_per_tenant(): void
    {
        $first = $this->createTenantWithDatabase();
        $second = $this->createTenantWithDatabase();

        $this->context->initialize($first);
        $firstRoot = Storage::disk('tenant')->path('');
        $firstCacheKey = app(PermissionRegistrar::class)->cacheKey;

        $this->context->initialize($second);
        $secondRoot = Storage::disk('tenant')->path('');

        $this->assertStringContainsString($first->uuid, $firstRoot);
        $this->assertStringContainsString($second->uuid, $secondRoot);
        $this->assertNotSame($firstCacheKey, app(PermissionRegistrar::class)->cacheKey);

        $this->context->end();
        $this->assertNull(config('filesystems.disks.tenant.root'));
    }

    public function test_schema_access_mode_is_only_used_for_migrations(): void
    {
        $tenant = $this->createTenantWithDatabase();
        $username = TenantDatabaseConnection::query()->where('tenant_id', $tenant->id)->value('username');

        $this->context->initialize($tenant);
        $this->assertSame($username, config('database.connections.tenant.username'));
        $this->assertFalse($this->context->hasSchemaAccess());

        $this->context->run($tenant, fn () => $this->assertTrue($this->context->hasSchemaAccess()), schemaAccess: true);

        $this->assertFalse($this->context->hasSchemaAccess());
        $this->assertSame($username, config('database.connections.tenant.username'));
    }

    public function test_failed_switch_keeps_the_previous_context(): void
    {
        $first = $this->createTenantWithDatabase(migrate: true);
        $broken = $this->createTenantWithDatabase();
        TenantDatabaseConnection::query()->where('tenant_id', $broken->id)->delete();

        $this->context->initialize($first);

        $this->assertThrows(fn () => $this->context->initialize(Tenant::query()->findOrFail($broken->id)), TenantDatabaseNotConfigured::class);

        // Başarısız geçiş önceki bağlamı bozmaz; hâlâ ilk işletmedeyiz.
        $this->assertTrue($this->context->tenant()->is($first));
        $this->assertSame(0, Branch::query()->count());
    }
}
