<?php

namespace Tests\Feature\Accounting;

use App\Modules\Core\Support\TenantSettings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\InteractsWithAccounting;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/** Gece mutabakatı bozuk bakiyeyi bulur, uyarır, kendiliğinden düzeltmez (Aşama 8). */
class ReconciliationTest extends TestCase
{
    use InteractsWithAccounting;
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAccounting('mutabakat');
        $this->product('MTB');
        $order = $this->closedService('100');
        $this->collect($this->accountOf($order), '40')->assertSessionHasNoErrors();
        $this->deliver($order)->assertSessionHasNoErrors();
    }

    /** @param  array{0: string, 1: string}  $corruption */
    #[DataProvider('corruptions')]
    public function test_corrupted_balance_is_found_and_reported_without_fixing(array $corruption, string $expected): void
    {
        $this->assertSame(0, Artisan::call('tenant:reconcile', ['--all' => true]), Artisan::output());
        $this->assertSame([], $this->db(fn () => app(TenantSettings::class)->get(TenantSettings::RECONCILIATION))['issues']);
        $this->open('/')->assertOk()->assertDontSee('Mutabakat uyarısı');

        [$table, $column] = $corruption;
        $this->db(fn () => DB::connection('tenant')->table($table)->limit(1)->update([$column => DB::raw("{$column} + 1")]));
        $before = $this->db(fn () => DB::connection('tenant')->table($table)->value($column));

        $this->assertSame(1, Artisan::call('tenant:reconcile', ['tenants' => [$this->tenant->code]]));
        $this->assertStringContainsString($expected, Artisan::output());
        $this->assertSame($before, $this->db(fn () => DB::connection('tenant')->table($table)->value($column)), 'Fark kendiliğinden düzeltilmez.');
        $this->open('/')->assertOk()->assertSee('Mutabakat uyarısı')->assertSee($expected);
        $this->loginAs('danisman', ['servis_danismani']);
        $this->open('/')->assertOk()->assertDontSee('Mutabakat uyarısı');
    }

    /** @return array<string, array{array{string, string}, string}> */
    public static function corruptions(): array
    {
        return [
            'cari' => [['current_accounts', 'balance'], 'Cari hesap'],
            'kasa' => [['cash_accounts', 'balance'], 'Kasa/banka'],
            'stok' => [['product_stocks', 'quantity'], 'Stok'],
            'servis' => [['service_orders', 'grand_total'], 'Servis'],
        ];
    }

    public function test_reconciliation_is_scheduled_nightly(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'tenant:reconcile --all'));
        $this->assertNotNull($event);
        $this->assertSame(['30 3 * * *', 'Europe/Istanbul'], [$event->expression, $event->timezone]);
    }
}
