<?php

namespace App\Modules\Tenancy;

use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Models\TenantDatabaseConnection;
use App\Modules\Tenancy\Exceptions\TenantContextMissing;
use App\Modules\Tenancy\Exceptions\TenantDatabaseNotConfigured;
use App\Modules\Tenancy\Exceptions\TenantNotAccessible;
use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\DatabaseManager;
use Illuminate\Filesystem\FilesystemManager;
use Spatie\Permission\PermissionRegistrar;

/**
 * Etkin işletme bağlamı.
 *
 * İşletme veritabanına yalnızca bu sınıf üzerinden kurulan bağlamla erişilir:
 * "tenant" bağlantısı, işletme dosya diski ve yetki önbelleği anahtarı burada ayarlanır
 * ve bağlam bittiğinde tamamen sıfırlanır. Bağlam yokken "tenant" bağlantısı istenirse
 * TenantContextMissing atılır (bkz. TenancyServiceProvider).
 */
class TenantContext
{
    public const CONNECTION = 'tenant';

    public const DISK = 'tenant';

    private ?Tenant $tenant = null;

    /** Bağlantı şema yetkili hesapla mı kuruldu (yalnızca migration için). */
    private bool $schemaAccess = false;

    /** "tenant" bağlantısının boş (bağlamsız) yapılandırması; bağlam bitince geri yüklenir. */
    private readonly array $blankConnectionConfig;

    public function __construct(
        private readonly Config $config,
        private readonly DatabaseManager $db,
        private readonly FilesystemManager $filesystem,
    ) {
        $this->blankConnectionConfig = $this->config->get('database.connections.'.self::CONNECTION);
    }

    public function check(): bool
    {
        return $this->tenant !== null;
    }

    public function tenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function tenantOrFail(): Tenant
    {
        return $this->tenant ?? throw TenantContextMissing::forConnection(self::CONNECTION);
    }

    /**
     * Bağlamı verilen işletmeye kurar. Önceki bağlam varsa önce kapatılır.
     *
     * Uygulama, işletmenin yalnızca veri okuma/yazma (DML) yetkili kendi veritabanı kullanıcısıyla
     * bağlanır; tablo silme veya defter tetikleyicilerini kaldırma yetkisi yoktur. $schemaAccess
     * yalnızca migration çalıştırılırken kullanılır ve sunucunun kurulum hesabıyla bağlanır.
     */
    public function initialize(Tenant $tenant, bool $schemaAccess = false): void
    {
        if ($this->tenant?->is($tenant) && $this->schemaAccess === $schemaAccess) {
            return;
        }

        if ($tenant->status === TenantStatus::Purged) {
            throw TenantNotAccessible::forTenant($tenant->code, $tenant->status->value);
        }

        $connection = TenantDatabaseConnection::query()
            ->with('server')
            ->where('tenant_id', $tenant->getKey())
            ->first();

        if ($connection === null || $connection->server === null || ! $connection->server->is_active) {
            throw TenantDatabaseNotConfigured::forTenant($tenant->code);
        }

        $this->end();

        $this->config->set('database.connections.'.self::CONNECTION, array_merge($this->blankConnectionConfig, [
            'host' => $connection->server->host,
            'port' => $connection->server->port,
            'database' => $connection->database_name,
            'username' => $schemaAccess ? $connection->server->provisioner_username : $connection->username,
            'password' => $schemaAccess ? $connection->server->provisioner_password : $connection->password,
        ]));

        $this->config->set('filesystems.disks.'.self::DISK.'.root', $this->storageRoot($tenant));

        $this->tenant = $tenant;
        $this->schemaAccess = $schemaAccess;

        $this->resetPermissionCache($tenant);
    }

    /**
     * Bağlamı kapatır: bağlantı koparılır, yapılandırma boş hale döner.
     */
    public function end(): void
    {
        $this->db->purge(self::CONNECTION);
        $this->config->set('database.connections.'.self::CONNECTION, $this->blankConnectionConfig);
        $this->config->set('filesystems.disks.'.self::DISK.'.root', null);
        $this->filesystem->forgetDisk(self::DISK);

        $this->tenant = null;
        $this->schemaAccess = false;

        $this->resetPermissionCache(null);
    }

    /**
     * Verilen işlemi işletme bağlamında çalıştırır; sonunda önceki bağlam geri yüklenir.
     *
     * @template T
     *
     * @param  Closure(Tenant): T  $callback
     * @return T
     */
    public function run(Tenant $tenant, Closure $callback, bool $schemaAccess = false): mixed
    {
        $previous = $this->tenant;
        $previousSchemaAccess = $this->schemaAccess;

        $this->initialize($tenant, $schemaAccess);

        try {
            return $callback($tenant);
        } finally {
            if ($previous !== null) {
                $this->initialize($previous, $previousSchemaAccess);
            } else {
                $this->end();
            }
        }
    }

    public function hasSchemaAccess(): bool
    {
        return $this->schemaAccess;
    }

    /**
     * İşletme dosyalarının kök klasörü. Klasör adı tahmin edilemez UUID'dir, işletme kodu değildir.
     */
    public function storageRoot(Tenant $tenant): string
    {
        return storage_path('app/tenants/'.$tenant->uuid);
    }

    /**
     * Yetki önbelleği işletmeye göre ayrılır; bir işletmenin rolleri başka işletmeye taşınmaz.
     */
    private function resetPermissionCache(?Tenant $tenant): void
    {
        if (! app()->bound(PermissionRegistrar::class)) {
            return;
        }

        $registrar = app(PermissionRegistrar::class);
        $registrar->cacheKey = $tenant === null
            ? 'spatie.permission.cache.none'
            : 'spatie.permission.cache.tenant.'.$tenant->uuid;
        $registrar->clearPermissionsCollection();
    }
}
