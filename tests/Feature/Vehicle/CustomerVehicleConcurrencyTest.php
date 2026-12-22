<?php

namespace Tests\Feature\Vehicle;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Support\CustomerService;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vehicle\Support\VehicleService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\Support\InteractsWithTenantDatabases;
use Tests\TestCase;

/**
 * Paralel süreçlerle: aynı plakayı aynı anda kaydetmeye çalışan süreçlerden yalnız biri başarılı olur;
 * aynı anda açılan müşterilerin müşteri no ve cari kodları çakışmaz.
 * Süreçler master'daki işletme kaydını okuyabilsin diye transaction yerine gerçek kayıtlarla çalışır.
 */
class CustomerVehicleConcurrencyTest extends TestCase
{
    use DatabaseMigrations;
    use InteractsWithTenantDatabases;

    public function test_parallel_registrations_of_the_same_plate_create_exactly_one_vehicle(): void
    {
        $tenant = $this->createTenantWithDatabase(migrate: true);
        $ownerId = app(TenantContext::class)->run($tenant, fn () => app(CustomerService::class)->create([
            'type' => 'individual', 'first_name' => 'Paralel', 'last_name' => 'Sahip', 'phone' => '+905321112233',
        ])->id);

        $code = sprintf(
            '$t = %s::query()->findOrFail(%d); app(%s::class)->run($t, function () { '
            .'$owner = %s::query()->findOrFail(%d); '
            .'try { app(%s::class)->create($owner, ["plate" => "34YRS001"]); echo "OK", PHP_EOL; } '
            .'catch (%s $e) { echo "DUPLICATE", PHP_EOL; } });',
            Tenant::class, $tenant->id, TenantContext::class,
            Customer::class, $ownerId,
            VehicleService::class, BusinessRuleViolation::class,
        );

        $outputs = $this->runParallel($code, 6);

        $this->assertSame(1, substr_count(implode('', $outputs), 'OK'), implode("\n", $outputs));
        $this->assertSame(5, substr_count(implode('', $outputs), 'DUPLICATE'), implode("\n", $outputs));
        $this->assertSame(1, app(TenantContext::class)->run($tenant, fn () => DB::connection('tenant')->table('vehicles')->where('plate', '34YRS001')->count()));
        $this->assertSame(1, app(TenantContext::class)->run($tenant, fn () => DB::connection('tenant')->table('vehicle_ownerships')->count()));
    }

    public function test_parallel_customers_get_unique_numbers_and_accounts(): void
    {
        $tenant = $this->createTenantWithDatabase(migrate: true);
        $perProcess = 10;

        $code = sprintf(
            '$t = %s::query()->findOrFail(%d); app(%s::class)->run($t, function () { '
            .'for ($i = 0; $i < %d; $i++) { $c = app(%s::class)->create(["type" => "corporate", "company_name" => "Firma ".uniqid(), "phone" => "+902161112233"]); echo $c->customer_no, PHP_EOL; } });',
            Tenant::class, $tenant->id, TenantContext::class, $perProcess, CustomerService::class,
        );

        $outputs = $this->runParallel($code, 4);
        preg_match_all('/^M-\d{6}$/m', implode("\n", $outputs), $matches);

        $expected = array_map(fn (int $n) => sprintf('M-%06d', $n), range(1, 4 * $perProcess));
        $numbers = $matches[0];
        sort($numbers);
        $this->assertSame($expected, $numbers);

        [$accounts, $codes] = app(TenantContext::class)->run($tenant, fn () => [
            DB::connection('tenant')->table('current_accounts')->count(),
            DB::connection('tenant')->table('current_accounts')->distinct()->count('code'),
        ]);
        $this->assertSame(4 * $perProcess, $accounts);
        $this->assertSame(4 * $perProcess, $codes);
    }

    /** @return list<string> */
    private function runParallel(string $code, int $processes): array
    {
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

        $outputs = [];
        foreach ($pool as $result) {
            $this->assertTrue($result->successful(), mb_substr($result->errorOutput().$result->output(), 0, 1500));
            $outputs[] = $result->output();
        }

        return $outputs;
    }
}
