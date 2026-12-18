<?php

namespace App\Modules\Tenancy;

use App\Modules\Tenancy\Exceptions\TenantContextMissing;
use App\Modules\Tenancy\Queue\TenantAwareJobs;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Queue\QueueManager;
use Illuminate\Support\ServiceProvider;

/**
 * İşletme (tenant) altyapısını kayıt eder.
 */
class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TenantContext::class);
        $this->app->singleton(TenantAwareJobs::class);
    }

    public function boot(): void
    {
        $this->guardTenantConnection();

        $this->app->make(TenantAwareJobs::class)->register(
            $this->app->make(QueueManager::class),
            $this->app->make(Dispatcher::class),
        );
    }

    /**
     * "tenant" bağlantısı yalnızca bağlam kuruluyken oluşturulabilir.
     * Bağlam yoksa hata verilir; boş yapılandırmayla yerel sunucuya bağlanma denenmez.
     */
    private function guardTenantConnection(): void
    {
        $this->app->make(DatabaseManager::class)->extend(
            TenantContext::CONNECTION,
            function (array $config, string $name) {
                if (! $this->app->make(TenantContext::class)->check()) {
                    throw TenantContextMissing::forConnection($name);
                }

                return $this->app->make(ConnectionFactory::class)->make($config, $name);
            },
        );
    }
}
