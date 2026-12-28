<?php

namespace Tests\Feature\Service;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Customer\Support\CustomerService;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Models\ServiceTrackingLink;
use App\Modules\Service\Support\ServiceIntake;
use App\Modules\Service\Support\ServiceStateMachine;
use App\Modules\Service\Support\ServiceTracking;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vehicle\Support\VehicleService;
use Database\Seeders\Tenant\TenantBaselineSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\Support\InteractsWithTenantDatabases;
use Tests\TestCase;

/**
 * Paralel süreçlerle: aynı anda açılan servislerin takip numaraları boşluksuz ve tekildir;
 * aynı sürümden yapılan eşzamanlı durum geçişlerinden yalnız biri kazanır;
 * aynı servise eşzamanlı oluşturulan takip bağlantısı tek kalır.
 */
class ServiceConcurrencyTest extends TestCase
{
    use DatabaseMigrations;
    use InteractsWithTenantDatabases;

    public function test_parallel_intakes_get_gapless_unique_tracking_numbers(): void
    {
        [$tenant, $vehicleIds] = $this->prepare(4);
        $perProcess = 5;

        $outputs = $this->runParallel(array_map(fn (int $vehicleId) => sprintf(
            '$t = %s::query()->findOrFail(%d); app(%s::class)->run($t, function () { '
            .'$actor = %s::query()->firstOrFail(); $branch = %s::query()->firstOrFail(); '
            .'for ($i = 0; $i < %d; $i++) { $o = app(%s::class)->open(["vehicle_id" => %d, "complaint" => "Paralel", "confirm_open_service" => true], $branch, $actor); echo $o->tracking_no, PHP_EOL; } });',
            Tenant::class, $tenant->id, TenantContext::class, Employee::class, Branch::class, $perProcess, ServiceIntake::class, $vehicleId,
        ), $vehicleIds));

        $year = now('Europe/Istanbul')->year;
        preg_match_all('/^S\d{4}-\d{6}$/m', implode("\n", $outputs), $matches);
        $numbers = $matches[0];
        sort($numbers);
        $this->assertSame(array_map(fn (int $n) => sprintf('S%d-%06d', $year, $n), range(1, 4 * $perProcess)), $numbers, implode("\n", $outputs));
        $this->assertSame(4 * $perProcess, app(TenantContext::class)->run($tenant, fn () => ServiceOrder::query()->distinct()->count('tracking_no')));
    }

    public function test_concurrent_transitions_from_the_same_version_only_one_wins(): void
    {
        [$tenant, $vehicleIds] = $this->prepare(1);
        $order = app(TenantContext::class)->run($tenant, fn () => app(ServiceIntake::class)->open(
            ['vehicle_id' => $vehicleIds[0], 'complaint' => 'Yarış'], Branch::query()->firstOrFail(), Employee::query()->firstOrFail(),
        ));

        $code = fn (string $to) => sprintf(
            '$t = %s::query()->findOrFail(%d); app(%s::class)->run($t, function () { '
            .'$actor = %s::query()->firstOrFail(); $o = %s::query()->findOrFail(%d); usleep(random_int(0, 50000)); '
            .'try { app(%s::class)->transition($o, %s::from("%s"), $actor, %d, ["reason" => "Paralel iptal"]); echo "WON", PHP_EOL; } '
            .'catch (%s $e) { echo "LOST", PHP_EOL; } });',
            Tenant::class, $tenant->id, TenantContext::class, Employee::class, ServiceOrder::class, $order->id,
            ServiceStateMachine::class, ServiceStatus::class, $to, $order->lock_version, BusinessRuleViolation::class,
        );

        $outputs = $this->runParallel([$code('diagnosing'), $code('in_progress'), $code('cancelled'), $code('diagnosing'), $code('cancelled')]);
        $all = implode('', $outputs);

        $this->assertSame(1, substr_count($all, 'WON'), $all);
        $this->assertSame(4, substr_count($all, 'LOST'), $all);
        [$fresh, $history] = app(TenantContext::class)->run($tenant, fn () => [
            ServiceOrder::query()->findOrFail($order->id),
            DB::connection('tenant')->table('service_order_status_history')->where('service_order_id', $order->id)->count(),
        ]);
        $this->assertSame($order->lock_version + 1, $fresh->lock_version);
        $this->assertSame(2, $history);
    }

    public function test_parallel_link_creation_leaves_a_single_link_with_one_code(): void
    {
        [$tenant, $vehicleIds] = $this->prepare(1);
        $order = app(TenantContext::class)->run($tenant, function () use ($vehicleIds): ServiceOrder {
            $order = app(ServiceIntake::class)->open(['vehicle_id' => $vehicleIds[0], 'complaint' => 'Eski servis'], Branch::query()->firstOrFail(), Employee::query()->firstOrFail());
            ServiceTrackingLink::query()->delete();

            return $order;
        });

        $code = sprintf(
            '$t = %s::query()->findOrFail(%d); app(%s::class)->run($t, function () { '
            .'$o = %s::query()->findOrFail(%d); $actor = %s::query()->firstOrFail(); usleep(random_int(0, 50000)); echo "HASH:", app(%s::class)->ensure($o, $actor)->token_hash, PHP_EOL; });',
            Tenant::class, $tenant->id, TenantContext::class, ServiceOrder::class, $order->id, Employee::class, ServiceTracking::class,
        );
        preg_match_all('/^HASH:(\w{64})$/m', implode("\n", $this->runParallel(array_fill(0, 4, $code))), $matches);

        $this->assertCount(4, $matches[1]);
        $stored = app(TenantContext::class)->run($tenant, fn () => ServiceTrackingLink::query()->pluck('token_hash')->all());
        $this->assertSame($stored, array_values(array_unique($matches[1])));
        $this->assertCount(1, $stored);
    }

    /** @return array{Tenant, list<int>} */
    private function prepare(int $vehicles): array
    {
        $tenant = $this->createTenantWithDatabase(migrate: true);

        $ids = app(TenantContext::class)->run($tenant, function () use ($vehicles): array {
            app(TenantBaselineSeeder::class)->run(app(TenantContext::class));
            Branch::query()->create(['code' => 'MRK', 'name' => 'Merkez', 'is_default' => true, 'is_active' => true]);
            $owner = Employee::query()->create(['first_name' => 'Sahip', 'last_name' => 'Test', 'status' => 'active']);
            $owner->assignRole('isletme_sahibi');
            $customer = app(CustomerService::class)->create(['type' => 'individual', 'first_name' => 'Paralel', 'last_name' => 'Müşteri', 'phone' => '+905321119999']);

            return array_map(fn (int $i) => app(VehicleService::class)->create($customer, ['plate' => sprintf('34PRL%03d', $i)])->id, range(1, $vehicles));
        });

        return [$tenant, $ids];
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    private function runParallel(array $codes): array
    {
        $env = [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'master',
            'DB_DATABASE' => config('database.connections.master.database'),
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
        ];

        $pool = Process::pool(function ($pool) use ($codes, $env): void {
            foreach ($codes as $code) {
                $pool->path(base_path())->env($env)->timeout(120)->command(['php', 'artisan', 'tinker', '--execute', $code]);
            }
        })->start()->wait();

        $outputs = [];
        foreach ($pool as $result) {
            $this->assertTrue($result->successful(), mb_substr($result->errorOutput().$result->output(), 0, 1500));
            $outputs[] = $result->output();
        }

        return $outputs;
    }
}
