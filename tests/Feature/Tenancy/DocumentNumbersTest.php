<?php

namespace Tests\Feature\Tenancy;

use App\Modules\Core\Support\DocumentNumbers;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\InteractsWithTenantDatabases;
use Tests\TestCase;

/** Yıllık belge numaralarında yıl, UTC'ye değil Türkiye saatine göre değişir. */
class DocumentNumbersTest extends TestCase
{
    use DatabaseMigrations;
    use InteractsWithTenantDatabases;

    public function test_yearly_numbers_switch_at_istanbul_new_year(): void
    {
        $tenant = $this->createTenantWithDatabase(migrate: true);

        app(TenantContext::class)->run($tenant, function (): void {
            $numbers = app(DocumentNumbers::class);
            $keys = ['service_order', 'payment', 'stock_count', 'stock_transfer'];
            $take = function () use ($numbers, $keys): array {
                $numbers->prepare(...$keys);

                return array_map(fn (string $key) => $numbers->next($key), $keys);
            };

            // İstanbul 31.12.2026 23:59:59
            $this->travelTo(Carbon::parse('2026-12-31 20:59:59', 'UTC'));
            $this->assertSame(['S2026-000001', 'T2026-000001', 'SY2026-0001', 'TR2026-0001'], $take());

            // İstanbul 01.01.2027 00:00, UTC hâlâ 2026
            $this->travelTo(Carbon::parse('2026-12-31 21:00:00', 'UTC'));
            $this->assertSame(['S2027-000001', 'T2027-000001', 'SY2027-0001', 'TR2027-0001'], $take());
            $this->assertSame(['S2027-000123', 'S2026-000123'], $numbers->candidates('service_order', 123));

            // İstanbul 03:00, UTC de 2027: aynı sayaç devam eder
            $this->travelTo(Carbon::parse('2027-01-01 00:00:00', 'UTC'));
            $this->assertSame(['S2027-000002', 'T2027-000002', 'SY2027-0002', 'TR2027-0002'], $take());

            $this->assertSame(['2026', '2027'], DB::connection('tenant')->table('number_sequences')
                ->where('key', 'service_order')->orderBy('period')->pluck('period')->all());
        });
    }
}
