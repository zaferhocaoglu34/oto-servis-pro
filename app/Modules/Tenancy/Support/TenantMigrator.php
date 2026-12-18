<?php

namespace App\Modules\Tenancy\Support;

use App\Modules\Platform\Enums\MigrationStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Models\TenantDatabaseConnection;
use App\Modules\Tenancy\Exceptions\TenantDatabaseNotConfigured;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Str;
use Throwable;

/**
 * İşletme veritabanı migration'larını (database/migrations/tenant) tek bir işletmeye uygular
 * ve şema sürümünü master'daki tenant_database_connections kaydına yazar.
 * Migration'lar sunucunun kurulum hesabıyla (şema yetkili) çalışır.
 */
class TenantMigrator
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Migrator $migrator,
    ) {}

    public static function path(): string
    {
        return database_path('migrations/tenant');
    }

    /**
     * Bekleyen migration'ları uygular.
     *
     * @return list<string> Bu çalıştırmada uygulanan migration adları
     */
    public function migrate(Tenant $tenant): array
    {
        $record = $this->connectionRecord($tenant);
        $record->forceFill(['migration_status' => MigrationStatus::Running])->save();

        try {
            $ran = $this->withTenantMigrator($tenant, function (): array {
                $repository = $this->migrator->getRepository();

                if (! $repository->repositoryExists()) {
                    $repository->createRepository();
                }

                $files = $this->migrator->run([self::path()]);

                return [array_map(fn (string $file) => $this->migrator->getMigrationName($file), $files), $repository->getRan()];
            });
        } catch (Throwable $e) {
            $record->forceFill([
                'migration_status' => MigrationStatus::Failed,
                'last_migration_error' => Str::limit($e->getMessage(), 2000),
            ])->save();

            throw $e;
        }

        [$applied, $allRan] = $ran;

        $record->forceFill([
            'migration_status' => MigrationStatus::UpToDate,
            'schema_version' => $allRan === [] ? null : end($allRan),
            'migrated_at' => now(),
            'last_migration_error' => null,
        ])->save();

        return $applied;
    }

    /**
     * Tüm işletme migration'larını geri alır (tablolar silinir). Yalnızca geliştirme ve testte kullanılır.
     *
     * @return list<string> Geri alınan migration adları
     */
    public function reset(Tenant $tenant): array
    {
        $record = $this->connectionRecord($tenant);

        $rolledBack = $this->withTenantMigrator($tenant, function (): array {
            if (! $this->migrator->getRepository()->repositoryExists()) {
                return [];
            }

            return array_map(
                fn (string $file) => $this->migrator->getMigrationName($file),
                $this->migrator->reset([self::path()]),
            );
        });

        $record->forceFill([
            'migration_status' => MigrationStatus::Pending,
            'schema_version' => null,
            'migrated_at' => null,
        ])->save();

        return $rolledBack;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withTenantMigrator(Tenant $tenant, callable $callback): mixed
    {
        return $this->context->run(
            $tenant,
            fn () => $this->migrator->usingConnection(TenantContext::CONNECTION, $callback),
            schemaAccess: true,
        );
    }

    private function connectionRecord(Tenant $tenant): TenantDatabaseConnection
    {
        return TenantDatabaseConnection::query()->where('tenant_id', $tenant->getKey())->first()
            ?? throw TenantDatabaseNotConfigured::forTenant($tenant->code);
    }
}
