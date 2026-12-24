<?php

namespace Tests\Feature\Inventory;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductStock;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Support\ProductService;
use App\Modules\Inventory\Support\StockAdjustments;
use App\Modules\Inventory\Support\TransferService;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Database\Seeders\Tenant\TenantBaselineSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\Support\InteractsWithTenantDatabases;
use Tests\TestCase;

/**
 * Paralel süreçlerle: eksi stok izni kapalıyken aynı parçayı aynı anda çıkan süreçler stoku eksiye düşüremez;
 * ters sırada ürün içeren eşzamanlı transferler kilitlenmeye (deadlock) girmez ve toplam miktar korunur.
 */
class StockConcurrencyTest extends TestCase
{
    use DatabaseMigrations;
    use InteractsWithTenantDatabases;

    public function test_parallel_issues_never_push_stock_below_zero(): void
    {
        [$tenant, $products, $warehouses] = $this->prepare(['10']);
        [$productId] = $products;

        $code = sprintf(
            '$t = %s::query()->findOrFail(%d); app(%s::class)->run($t, function () { '
            .'$actor = %s::query()->firstOrFail(); $p = %s::query()->with("unit")->findOrFail(%d); usleep(random_int(0, 30000)); '
            .'try { app(%s::class)->adjust($p, %d, "out", "3", "Paralel çıkış", $actor); echo "OK", PHP_EOL; } '
            .'catch (%s $e) { echo "SHORT", PHP_EOL; } });',
            Tenant::class, $tenant->id, TenantContext::class, Employee::class, Product::class, $productId,
            StockAdjustments::class, $warehouses[0], BusinessRuleViolation::class,
        );

        $all = implode('', $this->runParallel(array_fill(0, 6, $code)));

        $this->assertSame(3, substr_count($all, 'OK'), $all);
        $this->assertSame(3, substr_count($all, 'SHORT'), $all);
        $this->assertSame('1.000', $this->balance($tenant, $productId, $warehouses[0]));
        $this->assertLedgerMatches($tenant);
    }

    public function test_crossing_transfers_do_not_deadlock_and_preserve_totals(): void
    {
        [$tenant, $products, $warehouses] = $this->prepare(['100', '100']);
        [$p1, $p2] = $products;
        [$w1, $w2] = $warehouses;

        $code = fn (int $from, int $to, array $items) => sprintf(
            '$t = %s::query()->findOrFail(%d); app(%s::class)->run($t, function () { '
            .'$actor = %s::query()->firstOrFail(); for ($i = 0; $i < 5; $i++) { '
            .'app(%s::class)->create(%d, %d, %s, null, $actor); } echo "DONE", PHP_EOL; });',
            Tenant::class, $tenant->id, TenantContext::class, Employee::class, TransferService::class, $from, $to,
            var_export($items, true),
        );

        $forward = $code($w1, $w2, [['product_id' => $p2, 'quantity' => '2'], ['product_id' => $p1, 'quantity' => '1']]);
        $backward = $code($w2, $w1, [['product_id' => $p1, 'quantity' => '1'], ['product_id' => $p2, 'quantity' => '1']]);
        $all = implode('', $this->runParallel([$forward, $backward, $forward, $backward]));

        $this->assertSame(4, substr_count($all, 'DONE'), $all);
        // Başlangıç her depoda 50. İleri: 2 süreç x 5 x (p1 1, p2 2); geri: 2 süreç x 5 x (p1 1, p2 1).
        $this->assertSame(['50.000', '50.000'], [$this->balance($tenant, $p1, $w1), $this->balance($tenant, $p1, $w2)]);
        $this->assertSame(['40.000', '60.000'], [$this->balance($tenant, $p2, $w1), $this->balance($tenant, $p2, $w2)]);
        $this->assertSame(21, app(TenantContext::class)->run($tenant, fn () => DB::connection('tenant')->table('stock_transfers')->distinct()->count('transfer_no')));
        $this->assertLedgerMatches($tenant);
    }

    /**
     * Her ürün için iki depodan ilkine açılış stoku girer.
     *
     * @param  list<string>  $openings
     * @return array{Tenant, list<int>, list<int>}
     */
    private function prepare(array $openings): array
    {
        $tenant = $this->createTenantWithDatabase(migrate: true);

        [$products, $warehouses] = app(TenantContext::class)->run($tenant, function () use ($openings): array {
            app(TenantBaselineSeeder::class)->run(app(TenantContext::class));
            $branch = Branch::query()->create(['code' => 'MRK', 'name' => 'Merkez', 'is_default' => true, 'is_active' => true]);
            $owner = Employee::query()->create(['first_name' => 'Sahip', 'last_name' => 'Test', 'status' => 'active']);
            $owner->assignRole('isletme_sahibi');
            $w1 = Warehouse::query()->create(['branch_id' => $branch->id, 'code' => 'W1', 'name' => 'Ana', 'is_default' => true, 'is_active' => true]);
            $w2 = Warehouse::query()->create(['branch_id' => $branch->id, 'code' => 'W2', 'name' => 'Raf', 'is_default' => false, 'is_active' => true]);
            $unitId = Unit::query()->where('code', 'ADET')->value('id');

            $ids = [];
            foreach ($openings as $i => $quantity) {
                $ids[] = app(ProductService::class)->create([
                    'sku' => 'PRL-'.$i, 'name' => 'Paralel '.$i, 'unit_id' => $unitId, 'is_stock_tracked' => true,
                    'opening_quantity' => $quantity, 'opening_cost' => '10', 'opening_warehouse_id' => $w1->id,
                ], $owner)->id;
            }

            if (count($ids) > 1) {
                app(TransferService::class)->create($w1->id, $w2->id, array_map(fn ($id) => ['product_id' => $id, 'quantity' => '50'], $ids), 'Başlangıç', $owner);
            }

            return [$ids, [$w1->id, $w2->id]];
        });

        return [$tenant, $products, $warehouses];
    }

    private function balance(Tenant $tenant, int $productId, int $warehouseId): string
    {
        return app(TenantContext::class)->run($tenant, fn () => (string) ProductStock::query()->where('product_id', $productId)->where('warehouse_id', $warehouseId)->value('quantity'));
    }

    private function assertLedgerMatches(Tenant $tenant): void
    {
        $mismatch = app(TenantContext::class)->run($tenant, fn () => DB::connection('tenant')->select(
            'SELECT ps.product_id FROM product_stocks ps
             LEFT JOIN (SELECT product_id, warehouse_id, SUM(quantity) AS total FROM stock_movements GROUP BY product_id, warehouse_id) sm
               ON sm.product_id = ps.product_id AND sm.warehouse_id = ps.warehouse_id
             WHERE ps.quantity <> COALESCE(sm.total, 0)'
        ));
        $this->assertSame([], $mismatch);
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
