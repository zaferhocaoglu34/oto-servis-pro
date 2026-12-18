<?php

namespace App\Modules\Provisioning\Support;

use App\Modules\Platform\Models\Tenant;
use App\Modules\Provisioning\Exceptions\ProvisioningAlreadyRunning;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * İşletme bazında kurulum kilidi. MySQL GET_LOCK kullanılır; kilit süreçler ve sunucular
 * arasında geçerlidir ve bağlantı koparsa kendiliğinden bırakılır.
 */
class ProvisioningLock
{
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(Tenant $tenant, Closure $callback): mixed
    {
        $connection = DB::connection('master');
        // Kilit adları sunucu genelindedir; aynı sunucudaki farklı master veritabanları çakışmasın.
        $name = 'osp_prov_'.substr(sha1($connection->getDatabaseName()), 0, 12).'_'.$tenant->getKey();

        $acquired = (int) $connection->selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$name])->acquired;

        if ($acquired !== 1) {
            throw ProvisioningAlreadyRunning::forTenant($tenant->code);
        }

        try {
            return $callback();
        } finally {
            $connection->selectOne('SELECT RELEASE_LOCK(?) AS released', [$name]);
        }
    }
}
