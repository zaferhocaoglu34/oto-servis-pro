<?php

namespace App\Modules\Tenancy\Console;

use App\Modules\Accounting\Support\Reconciliation;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Tenancy\Console\Concerns\RunsForTenants;
use Illuminate\Console\Command;

/** Gece mutabakatı. Fark bulunan işletme listelenir ve komut başarısız döner; hiçbir bakiye değiştirilmez. */
class TenantReconcileCommand extends Command
{
    use RunsForTenants;

    protected $signature = 'tenant:reconcile
        {tenants?* : İşletme kodu (birden fazla verilebilir)}
        {--all : Veritabanı kurulmuş tüm işletmeleri denetle}';

    protected $description = 'Stok, cari, kasa ve servis toplamlarını hareketlerle karşılaştırır';

    public function handle(Reconciliation $reconciliation): int
    {
        return $this->forTenants(function (Tenant $tenant) use ($reconciliation): bool {
            $issues = $reconciliation->run($tenant->code);

            if ($issues === []) {
                $this->components->info("{$tenant->code}: fark yok.");

                return true;
            }

            $this->components->error("{$tenant->code}: ".count($issues).' fark bulundu.');
            array_map(fn (string $issue) => $this->line('  - '.$issue), $issues);

            return false;
        });
    }
}
