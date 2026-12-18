<?php

namespace App\Modules\Tenancy\Console;

use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Tenancy\Support\TenantMigrator;
use Illuminate\Console\Command;
use Throwable;

/**
 * Bekleyen işletme veritabanı migration'larını uygular.
 *
 * Belirli işletmeler kodlarıyla verilebilir ya da --all ile veritabanı kurulmuş tüm işletmelere
 * (aktif, askıda, iptal/saklama süresinde) gruplar halinde uygulanır. Bir işletmede hata olursa
 * diğerlerine devam edilir; hatalı işletmeler sonda listelenir ve komut başarısız döner.
 */
class TenantMigrateCommand extends Command
{
    protected $signature = 'tenant:migrate
        {tenants?* : İşletme kodu (birden fazla verilebilir)}
        {--all : Veritabanı kurulmuş tüm işletmelere uygula}
        {--chunk=50 : --all ile her grupta işlenecek işletme sayısı}';

    protected $description = 'İşletme veritabanı migration\'larını uygular';

    /** Toplu migration'a dahil edilen durumlar. Kurulumu süren işletmeleri kurulum hattı migrate eder. */
    public const BULK_STATUSES = [TenantStatus::Active, TenantStatus::Suspended, TenantStatus::Cancelled];

    /** @var list<string> */
    private array $failures = [];

    private int $processed = 0;

    public function handle(TenantMigrator $migrator): int
    {
        $codes = (array) $this->argument('tenants');
        $all = (bool) $this->option('all');

        if ($all === ($codes !== [])) {
            $this->components->error('İşletme kodu verin ya da yalnızca --all kullanın.');

            return self::INVALID;
        }

        if ($all) {
            $chunk = max(1, (int) $this->option('chunk'));

            Tenant::query()
                ->whereIn('status', self::BULK_STATUSES)
                ->whereHas('databaseConnection')
                ->chunkById($chunk, function ($tenants) use ($migrator): void {
                    foreach ($tenants as $tenant) {
                        $this->migrateOne($migrator, $tenant);
                    }
                });
        } else {
            foreach ($codes as $code) {
                $tenant = Tenant::query()->where('code', $code)->first();

                if ($tenant === null) {
                    $this->components->error("İşletme bulunamadı: {$code}");
                    $this->failures[] = $code;

                    continue;
                }

                $this->migrateOne($migrator, $tenant);
            }
        }

        $this->newLine();
        $this->line(sprintf('İşlenen: %d, başarısız: %d', $this->processed, count($this->failures)));

        if ($this->failures !== []) {
            $this->components->error('Başarısız işletmeler: '.implode(', ', $this->failures));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function migrateOne(TenantMigrator $migrator, Tenant $tenant): void
    {
        $this->processed++;

        try {
            $applied = $migrator->migrate($tenant);
        } catch (Throwable $e) {
            $this->components->error("{$tenant->code}: migration başarısız. {$e->getMessage()}");
            $this->failures[] = $tenant->code;

            return;
        }

        $this->components->info($applied === []
            ? "{$tenant->code}: şema güncel, uygulanacak migration yok."
            : "{$tenant->code}: ".count($applied).' migration uygulandı.');
    }
}
