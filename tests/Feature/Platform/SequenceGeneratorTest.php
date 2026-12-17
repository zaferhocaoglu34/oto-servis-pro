<?php

namespace Tests\Feature\Platform;

use App\Modules\Platform\Support\SequenceGenerator;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * Eşzamanlılık testi gerçek, commit edilmiş kayıtlar gerektirdiği için transaction
 * yerine her testte migration ile temiz veritabanı kullanır.
 */
class SequenceGeneratorTest extends TestCase
{
    use DatabaseMigrations;

    public function test_numbers_increase_per_key_and_period(): void
    {
        $generator = app(SequenceGenerator::class);

        $this->assertSame(1, $generator->next('invoice', '2026'));
        $this->assertSame(2, $generator->next('invoice', '2026'));
        $this->assertSame(1, $generator->next('invoice', '2027'));
        $this->assertSame('T000001', $generator->formatted('tenant', 'T', 6));
    }

    public function test_parallel_processes_never_receive_the_same_number(): void
    {
        $processes = 5;
        $perProcess = 20;
        $code = sprintf(
            'for ($i = 0; $i < %d; $i++) { echo app(%s::class)->next("parallel-test"), PHP_EOL; }',
            $perProcess,
            SequenceGenerator::class,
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

        $total = $processes * $perProcess;
        $this->assertCount($total, $numbers);
        $this->assertCount($total, array_unique($numbers), 'Aynı numara iki kez üretildi');
        $this->assertSame($total, max($numbers));
    }
}
