<?php

namespace Tests\Support;

use App\Modules\Platform\Enums\BusinessType;
use App\Modules\Platform\Enums\MigrationStatus;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\DatabaseServer;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Models\TenantDatabaseConnection;
use App\Modules\Tenancy\Support\TenantMigrator;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Testlerde gerçek işletme veritabanları oluşturur.
 *
 * Her işletme için ayrı bir MySQL veritabanı ve yalnızca o veritabanında veri okuma/yazma
 * (DML) yetkisi olan ayrı bir MySQL kullanıcısı açılır; canlıdaki kurulumla aynı yetki modeli.
 * Şema işlemleri sunucunun kurulum hesabıyla (testte root) yapılır. Test bitince hepsi silinir.
 */
trait InteractsWithTenantDatabases
{
    /** @var list<array{database: string, username: string}> */
    private array $createdTenantDatabases = [];

    private ?DatabaseServer $testDatabaseServer = null;

    protected function tearDownInteractsWithTenantDatabases(): void
    {
        if (app()->bound(TenantContext::class)) {
            app(TenantContext::class)->end();
        }

        $admin = $this->tenantAdminConnection();

        foreach ($this->createdTenantDatabases as $created) {
            $admin->statement("DROP DATABASE IF EXISTS `{$created['database']}`");
            $admin->statement("DROP USER IF EXISTS '{$created['username']}'@'%'");
        }

        $this->createdTenantDatabases = [];
        $admin->disconnect();
    }

    /**
     * Master kaydı, boş işletme veritabanı ve kısıtlı veritabanı kullanıcısı oluşturur.
     */
    protected function createTenantWithDatabase(?string $code = null, bool $migrate = false): Tenant
    {
        $suffix = Str::lower(Str::random(8));
        $code ??= 'T'.strtoupper(Str::random(6));
        $database = 'servis_test_'.$suffix;
        $username = 'tt_'.$suffix;
        $password = Str::password(24, symbols: false);

        $admin = $this->tenantAdminConnection();
        $admin->statement("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_tr_0900_ai_ci");
        $admin->statement("CREATE USER '{$username}'@'%' IDENTIFIED BY '{$password}'");
        $admin->statement("GRANT SELECT, INSERT, UPDATE, DELETE ON `{$database}`.* TO '{$username}'@'%'");
        $this->createdTenantDatabases[] = ['database' => $database, 'username' => $username];

        $tenant = Tenant::query()->create([
            'code' => $code,
            'subdomain' => Str::lower($code).'-'.$suffix,
            'legal_name' => "Test İşletmesi {$code} Ltd. Şti.",
            'display_name' => "Test {$code}",
            'business_type' => BusinessType::AutoService,
            'email' => "{$suffix}@example.test",
            'phone' => '+905551112233',
            'status' => TenantStatus::Active,
            'status_changed_at' => now(),
        ]);

        TenantDatabaseConnection::query()->create([
            'tenant_id' => $tenant->id,
            'database_server_id' => $this->testDatabaseServer()->id,
            'database_name' => $database,
            'username' => $username,
            'password' => $password,
            'migration_status' => MigrationStatus::Pending,
        ]);

        if ($migrate) {
            app(TenantMigrator::class)->migrate($tenant);
        }

        return $tenant;
    }

    protected function tenantDatabaseName(Tenant $tenant): string
    {
        return TenantDatabaseConnection::query()->where('tenant_id', $tenant->id)->value('database_name');
    }

    /** Veritabanı oluşturma/silme için ayrı yönetici bağlantısı (master transaction'ını etkilemez). */
    protected function tenantAdminConnection(): Connection
    {
        config(['database.connections.tenant_test_admin' => array_merge(
            config('database.connections.master'),
            ['database' => null],
        )]);

        return DB::connection('tenant_test_admin');
    }

    private function testDatabaseServer(): DatabaseServer
    {
        return $this->testDatabaseServer ??= DatabaseServer::query()->create([
            'name' => 'test-'.Str::lower(Str::random(8)),
            'host' => config('database.connections.master.host'),
            'port' => (int) config('database.connections.master.port'),
            'provisioner_username' => config('database.connections.master.username'),
            'provisioner_password' => (string) config('database.connections.master.password'),
        ]);
    }
}
