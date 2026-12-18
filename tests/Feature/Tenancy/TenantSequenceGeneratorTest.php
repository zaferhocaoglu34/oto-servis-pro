<?php

namespace Tests\Feature\Tenancy;

use App\Modules\Core\Support\TenantSequenceGenerator;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Process;
use Tests\Support\InteractsWithTenantDatabases;
use Tests\TestCase;

/**
 * Paralel süreçler master'daki işletme kaydını okuyabilsin diye transaction yerine
 * gerçek (commit edilmiş) kayıtlarla çalışır.
 */
class TenantSequenceGeneratorTest extends TestCase
{
    use DatabaseMigrations;
    use InteractsWithTenantDatabases;

    public function test_numbers_are_separate_per_tenant(): void
    {
        $first = $this->createTenantWithDatabase(migrate: true);
        $second = $this->createTenantWithDatabase(migrate: true);
        $context = app(TenantContext::class);
        $generator = app(TenantSequenceGenerator::class);

        $context->run($first, fn () => [$generator->next('customer'), $generator->next('customer')]);
        $this->assertSame(1, $context->run($second, fn () => $generator->next('customer')));
        $this->assertSame('S2026-000003', $context->run($first, fn () => $generator->formatted('customer', 'S2026-', 6)));
    }

    public function test_parallel_processes_get_unique_gapless_numbers_within_a_tenant(): void
    {
        $tenant = $this->createTenantWithDatabase(migrate: true);
        $processes = 5;
        $perProcess = 20;
        $code = sprintf(
            'app(%s::class)->initialize(%s::query()->findOrFail(%d)); for ($i = 0; $i < %d; $i++) { echo app(%s::class)->next("service_order", "2026"), PHP_EOL; }',
            TenantContext::class,
            Tenant::class,
            $tenant->id,
            $perProcess,
            TenantSequenceGenerator::class,
        );

        $env = [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'master',
            'DB_DATABASE' => config('database.connections.master.database'),
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
        ];

        $pool = Process::pool(function ($pool) use ($processes, $code, $env): void {
            for ($i = 0; $i < $processes; $i++) {
                $pool->path(base_path())->env($env)->timeout(120)->command(['php', 'artisan', 'tinker', '--execute', $code]);
            }
        })->start()->wait();

        $numbers = [];
        foreach ($pool as $result) {
            $this->assertTrue($result->successful(), mb_substr($result->errorOutput().$result->output(), 0, 1500));
            preg_match_all('/^\d+$/m', $result->output(), $matches);
            $numbers = array_merge($numbers, array_map('intval', $matches[0]));
        }

        sort($numbers);
        $this->assertSame(range(1, $processes * $perProcess), $numbers);
    }
}
