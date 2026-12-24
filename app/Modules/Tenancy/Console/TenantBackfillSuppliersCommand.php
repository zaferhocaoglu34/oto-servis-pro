<?php

namespace App\Modules\Tenancy\Console;

use App\Modules\Accounting\Support\SupplierPostings;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Tenancy\Console\Concerns\RunsForTenants;
use Illuminate\Console\Command;

/**
 * Aşama 8 geçişi: tedarikçilere cari hesap açar ve önceden kesinleşmiş alış faturalarını borç yazar.
 * Tekrar çalıştırılabilir; aktarılmış fatura ikinci kez yazılmaz.
 */
class TenantBackfillSuppliersCommand extends Command
{
    use RunsForTenants;

    protected $signature = 'tenant:backfill-suppliers
        {tenants?* : İşletme kodu (birden fazla verilebilir)}
        {--all : Veritabanı kurulmuş tüm işletmelere uygula}';

    protected $description = 'Tedarikçi carilerini açar ve kesinleşmiş alış faturalarını cariye aktarır';

    public function handle(SupplierPostings $postings): int
    {
        return $this->forTenants(function (Tenant $tenant) use ($postings): bool {
            $result = $postings->backfill();
            $this->components->info("{$tenant->code}: {$result['accounts']} cari açıldı, {$result['invoices']} fatura aktarıldı.");

            return true;
        });
    }
}
