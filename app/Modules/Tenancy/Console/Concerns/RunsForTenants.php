<?php

namespace App\Modules\Tenancy\Console\Concerns;

use App\Modules\Platform\Models\Tenant;
use App\Modules\Tenancy\Console\TenantMigrateCommand;
use App\Modules\Tenancy\TenantContext;
use Throwable;

/**
 * Kodu verilen ya da --all ile kurulu bütün işletmelerde sırayla iş yapan komutlar. Bir işletmedeki hata
 * diğerlerini durdurmaz; komut sonda başarısız döner.
 */
trait RunsForTenants
{
    /** @param  callable(Tenant): bool  $action  İşletme bağlamında çalışır; false dönerse komut başarısız sayılır. */
    private function forTenants(callable $action): int
    {
        $codes = (array) $this->argument('tenants');
        $all = (bool) $this->option('all');

        if ($all === ($codes !== [])) {
            $this->components->error('İşletme kodu verin ya da yalnızca --all kullanın.');

            return self::INVALID;
        }

        $ok = true;
        $run = function (Tenant $tenant) use ($action, &$ok): void {
            try {
                $ok = app(TenantContext::class)->run($tenant, $action) && $ok;
            } catch (Throwable $e) {
                report($e);
                $this->components->error("{$tenant->code}: işlem başarısız. {$e->getMessage()}");
                $ok = false;
            }
        };

        if ($all) {
            Tenant::query()->whereIn('status', TenantMigrateCommand::BULK_STATUSES)->whereHas('databaseConnection')->chunkById(50, fn ($tenants) => $tenants->each($run));
        } else {
            foreach ($codes as $code) {
                $tenant = Tenant::query()->where('code', $code)->first();

                if ($tenant === null) {
                    $this->components->error("İşletme bulunamadı: {$code}");
                    $ok = false;

                    continue;
                }

                $run($tenant);
            }
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
