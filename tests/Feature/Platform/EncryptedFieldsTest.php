<?php

namespace Tests\Feature\Platform;

use App\Modules\Platform\Enums\BusinessType;
use App\Modules\Platform\Enums\MigrationStatus;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\DatabaseServer;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Models\TenantDatabaseConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EncryptedFieldsTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_passwords_are_stored_encrypted_and_hidden(): void
    {
        $server = DatabaseServer::query()->create([
            'name' => 'db-tr-01', 'host' => '10.0.0.5', 'port' => 3306,
            'provisioner_username' => 'provisioner', 'provisioner_password' => 'sunucu-parolasi',
        ]);

        $tenant = Tenant::query()->create([
            'code' => 'T000001', 'subdomain' => 'ornekservis', 'legal_name' => 'Örnek Oto Servis Ltd. Şti.',
            'display_name' => 'Örnek Servis', 'business_type' => BusinessType::AutoService,
            'email' => 'info@ornek.test', 'phone' => '+905550000000',
            'status' => TenantStatus::Pending, 'status_changed_at' => now(),
        ]);

        $connection = TenantDatabaseConnection::query()->create([
            'tenant_id' => $tenant->id, 'database_server_id' => $server->id,
            'database_name' => 'servis_000001', 'username' => 'svc_000001',
            'password' => 'isletme-parolasi', 'migration_status' => MigrationStatus::Pending,
        ]);

        $raw = DB::connection('master')->table('tenant_database_connections')->value('password');
        $rawServer = DB::connection('master')->table('database_servers')->value('provisioner_password');

        $this->assertNotSame('isletme-parolasi', $raw);
        $this->assertNotSame('sunucu-parolasi', $rawServer);
        $this->assertSame('isletme-parolasi', $connection->fresh()->password);
        $this->assertArrayNotHasKey('password', $connection->toArray());
        $this->assertArrayNotHasKey('provisioner_password', $server->toArray());

        // Uuid otomatik üretilir ve rota anahtarıdır.
        $this->assertNotEmpty($tenant->uuid);
        $this->assertSame('uuid', $tenant->getRouteKeyName());
        $this->assertSame(TenantStatus::Pending, $tenant->fresh()->status);
    }
}
