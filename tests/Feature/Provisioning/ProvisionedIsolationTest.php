<?php

namespace Tests\Feature\Provisioning;

use App\Modules\Core\Models\Employee;
use App\Modules\Platform\Models\TenantDatabaseConnection;
use App\Modules\Platform\Models\User;
use App\Modules\Provisioning\TenantProvisioner;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/**
 * Kurulum hattının açtığı veritabanı kullanıcıları yalnızca kendi veritabanında veri okuyup
 * yazabilir; başka işletmenin veritabanına ve şema işlemlerine erişemez.
 */
class ProvisionedIsolationTest extends TestCase
{
    use InteractsWithProvisioning;
    use RefreshDatabase;

    public function test_provisioned_database_users_are_confined_to_their_own_database(): void
    {
        Mail::fake();
        $this->addProvisioningServer();
        $provisioner = app(TenantProvisioner::class);

        $a = $provisioner->start($this->provisioningRequest(['subdomain' => 'alfa']));
        $b = $provisioner->start($this->provisioningRequest(['subdomain' => 'beta']));

        $connA = TenantDatabaseConnection::query()->where('tenant_id', $a->id)->firstOrFail();
        $connB = TenantDatabaseConnection::query()->where('tenant_id', $b->id)->firstOrFail();
        $this->assertNotSame($connA->database_name, $connB->database_name);
        $this->assertNotSame($connA->username, $connB->username);

        config(['database.connections.as_tenant_a' => array_merge(config('database.connections.master'), [
            'database' => $connA->database_name,
            'username' => $connA->username,
            'password' => $connA->password,
        ])]);
        $asA = DB::connection('as_tenant_a');

        // Kendi veritabanında DML çalışır.
        $this->assertSame(1, $asA->table('employees')->count());

        $denied = [
            "SELECT COUNT(*) FROM `{$connB->database_name}`.employees",
            "INSERT INTO `{$connB->database_name}`.settings (`key`, `value`, created_at, updated_at) VALUES ('x', '1', NOW(), NOW())",
            'CREATE TABLE sizinti (id INT)',
            'DROP TABLE employees',
            'ALTER TABLE employees ADD COLUMN x INT',
            'SELECT COUNT(*) FROM `'.config('database.connections.master.database').'`.tenants',
            "CREATE USER 'kaçak'@'%' IDENTIFIED BY 'x'",
        ];

        foreach ($denied as $sql) {
            try {
                $asA->statement($sql);
                $this->fail("Yetkisiz işlem çalıştı: {$sql}");
            } catch (QueryException $e) {
                $this->assertMatchesRegularExpression('/denied|command denied/i', $e->getMessage(), $sql);
            }
        }

        $asA->disconnect();

        // Uygulama katmanında her bağlam yalnızca kendi sahibini görür.
        $ownerA = User::query()->where('email', 'ayse@alfa.example.test')->firstOrFail();
        $ownerB = User::query()->where('email', 'ayse@beta.example.test')->firstOrFail();
        $context = app(TenantContext::class);

        $this->assertSame([$ownerA->id], $context->run($a, fn () => Employee::query()->pluck('user_id')->all()));
        $this->assertSame([$ownerB->id], $context->run($b, fn () => Employee::query()->pluck('user_id')->all()));
    }
}
