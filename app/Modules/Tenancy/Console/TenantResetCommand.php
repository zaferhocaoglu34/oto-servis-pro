<?php

namespace App\Modules\Tenancy\Console;

use App\Modules\Platform\Models\Tenant;
use App\Modules\Tenancy\Support\TenantMigrator;
use Illuminate\Console\Command;

/**
 * Bir işletme veritabanındaki tüm tabloları geri alır. Canlı ortamda çalışmaz.
 */
class TenantResetCommand extends Command
{
    protected $signature = 'tenant:reset {tenant : İşletme kodu} {--force : Onay sormadan çalıştır}';

    protected $description = 'İşletme veritabanı migration\'larını geri alır (yalnızca geliştirme ve test)';

    public function handle(TenantMigrator $migrator): int
    {
        if ($this->laravel->isProduction()) {
            $this->components->error('Bu komut canlı ortamda çalıştırılamaz.');

            return self::FAILURE;
        }

        $tenant = Tenant::query()->where('code', $this->argument('tenant'))->first();

        if ($tenant === null) {
            $this->components->error('İşletme bulunamadı: '.$this->argument('tenant'));

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("{$tenant->code} işletmesinin tüm tabloları silinecek. Devam edilsin mi?")) {
            return self::FAILURE;
        }

        $rolledBack = $migrator->reset($tenant);

        $this->components->info("{$tenant->code}: ".count($rolledBack).' migration geri alındı.');

        return self::SUCCESS;
    }
}
