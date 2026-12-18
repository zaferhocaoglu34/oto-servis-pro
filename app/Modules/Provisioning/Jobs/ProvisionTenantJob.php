<?php

namespace App\Modules\Provisioning\Jobs;

use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Provisioning\Exceptions\ProvisioningAlreadyRunning;
use App\Modules\Provisioning\TenantProvisioner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * İşletme kurulumunun 3–9. adımlarını çalıştırır. Hata durumunda yapılandırmadaki aralıklarla
 * (varsayılan 1, 5, 15 dk) yeniden denenir; denemeler bitince işletme "kurulum hatalı" olur.
 *
 * Bu iş master üzerinde çalışır; tenant bağlamını adımlar kendisi kurar, bu yüzden iş yükünde
 * tenant_id taşınmaz.
 */
class ProvisionTenantJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries;

    public int $timeout = 600;

    public function __construct(public readonly int $tenantId)
    {
        $this->tries = count($this->backoff()) + 1;
        // Kayıt/oluşturma transaction'ı commit edilmeden iş çalışmaz.
        $this->afterCommit();
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return array_values(array_map('intval', (array) config('platform.provisioning.retry_backoff', [60, 300, 900])));
    }

    public function handle(TenantProvisioner $provisioner): void
    {
        $tenant = Tenant::query()->find($this->tenantId);

        if ($tenant === null) {
            return;
        }

        try {
            $provisioner->run($tenant);
        } catch (ProvisioningAlreadyRunning) {
            // Aynı işletme için başka bir süreç çalışıyor; o süreç tamamlayacak.
            $this->delete();
        }
    }

    public function failed(Throwable $exception): void
    {
        $tenant = Tenant::query()->find($this->tenantId);

        if ($tenant !== null && $tenant->status !== TenantStatus::Active) {
            app(TenantProvisioner::class)->markFailed($tenant, $exception);
        }
    }
}
