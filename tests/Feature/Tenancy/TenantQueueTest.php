<?php

namespace Tests\Feature\Tenancy;

use App\Modules\Core\Models\Branch;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Tests\Support\InteractsWithTenantDatabases;
use Tests\TestCase;

class TenantQueueTest extends TestCase
{
    use InteractsWithTenantDatabases;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        RecordTenantJob::$seen = [];
    }

    public function test_job_runs_in_the_tenant_it_was_dispatched_from(): void
    {
        $first = $this->createTenantWithDatabase('QA0001', migrate: true);
        $context = app(TenantContext::class);

        $context->run($first, function () {
            Branch::query()->create(['code' => 'Q1', 'name' => 'Kuyruk şubesi']);
            RecordTenantJob::dispatch();
        });

        RecordTenantJob::dispatch();

        $this->assertSame([['QA0001', 1], [null, null]], RecordTenantJob::$seen);
        $this->assertFalse($context->check());
    }

    public function test_worker_switches_to_the_jobs_tenant_and_restores_afterwards(): void
    {
        $first = $this->createTenantWithDatabase(migrate: true);
        $second = $this->createTenantWithDatabase(migrate: true);
        $context = app(TenantContext::class);

        // Çalışan süreç ikinci işletmede kalmışken birinci işletmenin işi gelir.
        $context->initialize($second);

        $job = new SyncJob($this->app, json_encode(['tenant_id' => $first->id, 'job' => 'x', 'data' => []]), 'sync', 'default');
        event(new JobProcessing('sync', $job));
        $this->assertTrue($context->tenant()->is($first));
        event(new JobProcessed('sync', $job));
        $this->assertTrue($context->tenant()->is($second));

        // İşletmesiz iş (örn. platform işi) çalışırken bağlam kapalıdır.
        $platformJob = new SyncJob($this->app, json_encode(['job' => 'x', 'data' => []]), 'sync', 'default');
        event(new JobProcessing('sync', $platformJob));
        $this->assertFalse($context->check());
        event(new JobProcessed('sync', $platformJob));
        $this->assertTrue($context->tenant()->is($second));
    }
}

class RecordTenantJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** @var list<array{0: ?string, 1: ?int}> */
    public static array $seen = [];

    public function handle(TenantContext $context): void
    {
        self::$seen[] = [
            $context->tenant()?->code,
            $context->check() ? Branch::query()->count() : null,
        ];
    }
}
