<?php

namespace App\Modules\Tenancy\Console;

use App\Modules\Platform\Models\Tenant;
use App\Modules\Tenancy\Support\TenantMigrator;
use Illuminate\Console\Command;
use Throwable;

/**
 * Bekleyen işletme veritabanı migration'larını belirtilen işletmelere uygular.
 * Tüm işletmelere toplu ve gruplu uygulama Aşama 3'te eklenecektir.
 */
class TenantMigrateCommand extends Command
{
    protected $signature = 'tenant:migrate {tenants* : İşletme kodu (birden fazla verilebilir)}';

    protected $description = 'İşletme veritabanı migration\'larını uygular';

    public function handle(TenantMigrator $migrator): int
    {
        $failed = false;

        foreach ($this->argument('tenants') as $code) {
            $tenant = Tenant::query()->where('code', $code)->first();

            if ($tenant === null) {
                $this->components->error("İşletme bulunamadı: {$code}");
                $failed = true;

                continue;
            }

            try {
                $applied = $migrator->migrate($tenant);
            } catch (Throwable $e) {
                $this->components->error("{$code}: migration başarısız. {$e->getMessage()}");
                $failed = true;

                continue;
            }

            $this->components->info($applied === []
                ? "{$code}: şema güncel, uygulanacak migration yok."
                : "{$code}: ".count($applied).' migration uygulandı.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
