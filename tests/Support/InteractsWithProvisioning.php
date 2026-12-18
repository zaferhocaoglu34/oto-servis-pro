<?php

namespace Tests\Support;

use App\Modules\Platform\Enums\BillingCycle;
use App\Modules\Platform\Enums\BusinessType;
use App\Modules\Platform\Models\DatabaseServer;
use App\Modules\Platform\Models\PlatformAdmin;
use App\Modules\Provisioning\Data\ProvisioningRequest;
use App\Modules\Tenancy\TenantContext;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Kurulum hattı testleri: master'a paket ve veritabanı sunucusu kaydı açar, test bitince
 * kurulumun oluşturduğu işletme veritabanlarını ve MySQL kullanıcılarını siler.
 *
 * Testler phpunit.xml'deki ayrı öneki (tservis_/tts_) kullanır; geliştirme veritabanlarına dokunmaz.
 */
trait InteractsWithProvisioning
{
    protected ?DatabaseServer $provisioningServer = null;

    protected function setUpInteractsWithProvisioning(): void
    {
        $this->seed([FeatureSeeder::class, SubscriptionPlanSeeder::class, SystemSettingSeeder::class]);
        $this->dropProvisionedDatabases();
    }

    protected function tearDownInteractsWithProvisioning(): void
    {
        if (app()->bound(TenantContext::class)) {
            app(TenantContext::class)->end();
        }

        $this->dropProvisionedDatabases();
    }

    protected function addProvisioningServer(array $attributes = []): DatabaseServer
    {
        return $this->provisioningServer = DatabaseServer::query()->create(array_merge([
            'name' => 'db-'.Str::lower(Str::random(6)),
            'host' => config('database.connections.master.host'),
            'port' => (int) config('database.connections.master.port'),
            'provisioner_username' => config('database.connections.master.username'),
            'provisioner_password' => (string) config('database.connections.master.password'),
            'max_tenants' => 500,
        ], $attributes));
    }

    protected function provisioningRequest(array $overrides = []): ProvisioningRequest
    {
        $subdomain = $overrides['subdomain'] ?? 'firma'.Str::lower(Str::random(5));

        return new ProvisioningRequest(...array_merge([
            'legalName' => 'Deneme Otomotiv Ltd. Şti.',
            'displayName' => 'Deneme Oto',
            'subdomain' => $subdomain,
            'businessType' => BusinessType::AutoService,
            'email' => "info@{$subdomain}.example.test",
            'phone' => '+905551112233',
            'ownerName' => 'Ayşe Yılmaz',
            'ownerEmail' => "ayse@{$subdomain}.example.test",
            'planCode' => 'baslangic',
            'billingCycle' => BillingCycle::Monthly,
        ], $overrides, ['subdomain' => $subdomain]));
    }

    protected function makeSuperAdmin(): PlatformAdmin
    {
        $admin = PlatformAdmin::query()->create([
            'name' => 'Süper Admin',
            'email' => 'super@example.test',
            'password' => 'Guclu-Sifre-2026!',
            'is_active' => true,
        ]);

        $admin->forceFill([
            'two_factor_secret' => app(Google2FA::class)->generateSecretKey(32),
            'two_factor_recovery_codes' => ['AAAAA-BBBBB'],
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $admin->fresh();
    }

    protected function serverAdmin(): Connection
    {
        config(['database.connections.provisioning_test_admin' => array_merge(
            config('database.connections.master'),
            ['database' => null],
        )]);

        return DB::connection('provisioning_test_admin');
    }

    protected function databaseExists(string $name): bool
    {
        return $this->serverAdmin()->selectOne('SELECT 1 AS found FROM information_schema.schemata WHERE schema_name = ?', [$name]) !== null;
    }

    /** Test önekine sahip tüm işletme veritabanlarını ve kullanıcılarını siler. */
    private function dropProvisionedDatabases(): void
    {
        $dbPrefix = (string) config('platform.tenant_database.database_prefix');
        $userPrefix = (string) config('platform.tenant_database.user_prefix');

        // Güvenlik: yalnızca test önekleriyle çalışır.
        if (! str_starts_with($dbPrefix, 't') || ! str_starts_with($userPrefix, 't') || $dbPrefix === 'servis_') {
            $this->fail('Kurulum testleri yalnızca test önekiyle (phpunit.xml TENANT_DB_PREFIX) çalıştırılabilir.');
        }

        $admin = $this->serverAdmin();

        foreach ($admin->select('SELECT schema_name AS name FROM information_schema.schemata WHERE schema_name REGEXP ?', ['^'.$dbPrefix.'[0-9]{6}$']) as $row) {
            $admin->statement("DROP DATABASE IF EXISTS `{$row->name}`");
        }

        foreach ($admin->select('SELECT user, host FROM mysql.user WHERE user REGEXP ?', ['^'.$userPrefix.'[0-9]{6}$']) as $row) {
            $admin->statement('DROP USER IF EXISTS '.$admin->getPdo()->quote($row->user).'@'.$admin->getPdo()->quote($row->host));
        }

        $admin->disconnect();
    }
}
