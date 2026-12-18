<?php

namespace App\Modules\Tenancy\Queue;

use App\Modules\Platform\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\QueueManager;

/**
 * Kuyruk işlerinin işletme bağlamını taşır.
 *
 * İş kuyruğa atılırken etkin işletmenin kimliği yüke (payload) eklenir. İş çalışmaya
 * başlarken bağlam bu kimlikle yeniden kurulur; kimlik yoksa bağlam kapatılır, böylece
 * bir önceki işten kalan bağlantı asla kullanılmaz. İş bitince önceki bağlam geri yüklenir
 * (eşzamanlı "sync" kuyrukta istek bağlamı bozulmasın diye).
 */
class TenantAwareJobs
{
    public const PAYLOAD_KEY = 'tenant_id';

    /** @var list<Tenant|null> */
    private array $previous = [];

    public function __construct(private readonly TenantContext $context) {}

    public function register(QueueManager $queue, Dispatcher $events): void
    {
        $queue->createPayloadUsing(function (): array {
            $tenant = $this->context->tenant();

            return $tenant === null ? [] : [self::PAYLOAD_KEY => $tenant->getKey()];
        });

        $events->listen(JobProcessing::class, function (JobProcessing $event): void {
            $this->previous[] = $this->context->tenant();

            $tenantId = $event->job->payload()[self::PAYLOAD_KEY] ?? null;

            if ($tenantId === null) {
                $this->context->end();

                return;
            }

            $this->context->initialize(Tenant::query()->findOrFail($tenantId));
        });

        $events->listen([JobProcessed::class, JobExceptionOccurred::class], function (): void {
            if ($this->previous === []) {
                $this->context->end();

                return;
            }

            $previous = array_pop($this->previous);

            if ($previous === null) {
                $this->context->end();
            } else {
                $this->context->initialize($previous);
            }
        });
    }
}
