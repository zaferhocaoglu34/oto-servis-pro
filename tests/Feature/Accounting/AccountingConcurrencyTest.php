<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Enums\CashMovementType;
use App\Modules\Accounting\Models\CashAccount;
use App\Modules\Accounting\Models\CurrentAccount;
use App\Modules\Accounting\Support\CashAccountService;
use App\Modules\Accounting\Support\PaymentService;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Models\Setting;
use App\Modules\Customer\Support\CustomerService;
use App\Modules\Inventory\Models\PurchaseInvoice;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Support\ProductService;
use App\Modules\Inventory\Support\PurchaseService;
use App\Modules\Inventory\Support\SupplierService;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Support\ServiceIntake;
use App\Modules\Service\Support\ServiceLines;
use App\Modules\Service\Support\ServiceStateMachine;
use App\Modules\Tenancy\TenantContext;
use Database\Seeders\Tenant\TenantBaselineSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Tests\Support\InteractsWithTenantDatabases;
use Tests\TestCase;

/**
 * Paralel süreçlerle cari ve kasa: kayıp güncelleme, çift kayıt ve kilitlenme (deadlock) olmamalı (Aşama 8).
 */
class AccountingConcurrencyTest extends TestCase
{
    use DatabaseMigrations;
    use InteractsWithTenantDatabases;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = $this->createTenantWithDatabase(migrate: true);

        $this->db(function (): void {
            app(TenantBaselineSeeder::class)->run(app(TenantContext::class));
            $branch = Branch::query()->create(['code' => 'MRK', 'name' => 'Merkez', 'is_default' => true, 'is_active' => true]);
            Warehouse::query()->create(['branch_id' => $branch->id, 'code' => 'W1', 'name' => 'Ana', 'is_default' => true, 'is_active' => true]);
            Employee::query()->create(['first_name' => 'Sahip', 'last_name' => 'Test', 'status' => 'active'])->assignRole('isletme_sahibi');
            CashAccount::query()->create(['branch_id' => $branch->id, 'account_type' => 'cash', 'name' => 'Kasa', 'is_active' => true]);
            CashAccount::query()->create(['branch_id' => $branch->id, 'account_type' => 'bank', 'name' => 'Banka', 'is_active' => true]);
        });
    }

    public function test_parallel_collections_and_repeated_form_keep_both_balances_correct(): void
    {
        [$order] = $this->services(1);
        $key = (string) Str::uuid7();
        $code = $this->code(
            '$a = '.CurrentAccount::class.'::query()->whereNotNull("customer_id")->sole(); $kasa = '.CashAccount::class.'::query()->where("name", "Kasa")->value("id"); '
            .'$s = app('.PaymentService::class.'::class); '
            // Her süreç aynı formu bir kez, kendi formlarını beş kez gönderir.
            .'$s->collect($a, ["amount" => "7", "cash_account_id" => $kasa, "idempotency_key" => "'.$key.'"], $actor); '
            .'for ($i = 0; $i < 5; $i++) { $s->collect($a, ["amount" => "10,10", "cash_account_id" => $kasa, "service_order_id" => $i % 2 ? '.$order.' : null, "idempotency_key" => (string) '.Str::class.'::uuid7()], $actor); }'
        );
        $this->runParallel(array_fill(0, 5, $code));

        $this->db(function (): void {
            $this->assertSame(26, DB::connection('tenant')->table('payments')->distinct()->count('payment_no'));
            $this->assertSame('-259.50', CurrentAccount::query()->whereNotNull('customer_id')->sole()->balance);
            $this->assertSame('259.50', CashAccount::query()->where('name', 'Kasa')->sole()->balance);
        });
        $this->assertReconciled();
    }

    public function test_same_service_closed_in_parallel_writes_one_debt(): void
    {
        $orders = $this->services(3);
        // Her süreç üç servisi de kapatmayı ve kapanan servise teslim + tahsilat yapmayı dener.
        $code = $this->code(
            'foreach (['.implode(',', $orders).'] as $id) { $o = '.ServiceOrder::class.'::query()->findOrFail($id); $m = app('.ServiceStateMachine::class.'::class); '
            .'try { $m->transition($o, '.ServiceStatus::class.'::Ready, $actor, null, []); echo "CLOSED", PHP_EOL; } catch ('.BusinessRuleViolation::class.' $e) {} '
            .'try { $m->transition($o, '.ServiceStatus::class.'::Delivered, $actor, null, ["delivered_to_name" => "X", "delivery_km" => 1000, "collection_amount" => "60", "collection_cash_account_id" => '
            .CashAccount::class.'::query()->where("name", "Kasa")->value("id"), "collection_key" => (string) '.Str::class.'::uuid7()]); echo "DELIVERED", PHP_EOL; } catch ('.BusinessRuleViolation::class.' $e) {} }'
        );
        $all = implode('', $this->runParallel(array_fill(0, 4, $code)));

        $this->assertSame([3, 3], [substr_count($all, 'CLOSED'), substr_count($all, 'DELIVERED')], $all);
        $this->db(function (): void {
            $this->assertSame(3, DB::connection('tenant')->table('account_transactions')->where('source_type', 'service_order')->count());
            $this->assertSame('120.00', CurrentAccount::query()->whereNotNull('customer_id')->sole()->balance);
        });
        $this->assertReconciled();
    }

    public function test_opposite_transfers_payments_and_purchases_do_not_deadlock(): void
    {
        $this->services(1);
        $invoices = $this->purchases(4);
        [$kasa, $banka] = $this->db(function (): array {
            $ids = [CashAccount::query()->where('name', 'Kasa')->value('id'), CashAccount::query()->where('name', 'Banka')->value('id')];
            app(CashAccountService::class)->record(CashAccount::query()->findOrFail($ids[0]), ['type' => CashMovementType::Opening->value, 'amount' => '1000', 'description' => 'Açılış', 'idempotency_key' => (string) Str::uuid7()], Employee::query()->firstOrFail());

            return $ids;
        });

        $code = fn (int $from, int $to, string $amount, int $invoice) => $this->code(
            '$from = '.CashAccount::class.'::query()->findOrFail('.$from.'); $to = '.CashAccount::class.'::query()->findOrFail('.$to.'); '
            .'$customer = '.CurrentAccount::class.'::query()->whereNotNull("customer_id")->sole(); $supplier = '.CurrentAccount::class.'::query()->whereNotNull("supplier_id")->sole(); '
            .'$key = fn () => (string) '.Str::class.'::uuid7(); '
            .'for ($i = 0; $i < 4; $i++) { '
            .'app('.CashAccountService::class.'::class)->transfer($from, $to, ["amount" => "'.$amount.'", "commission" => "1", "idempotency_key" => $key()], $actor); '
            .'app('.PaymentService::class.'::class)->collect($customer, ["amount" => "5", "cash_account_id" => $from->id, "idempotency_key" => $key()], $actor); '
            .'app('.PaymentService::class.'::class)->paySupplier($supplier, ["amount" => "2", "cash_account_id" => $to->id, "idempotency_key" => $key()], $actor); } '
            .'app('.PurchaseService::class.'::class)->post('.PurchaseInvoice::class.'::query()->findOrFail('.$invoice.'), $actor);'
        );
        $this->runParallel([$code($kasa, $banka, '10', $invoices[0]), $code($banka, $kasa, '20', $invoices[1]), $code($kasa, $banka, '10', $invoices[2]), $code($banka, $kasa, '20', $invoices[3])]);

        $this->db(function (): void {
            // Kasa: 1000 + 8x20 − 8x(10+1) + 8x5 − 8x2; banka: 8x10 − 8x(20+1) + 8x5 − 8x2.
            $this->assertSame(['1096.00', '-64.00'], [CashAccount::query()->where('name', 'Kasa')->sole()->balance, CashAccount::query()->where('name', 'Banka')->sole()->balance]);
            $this->assertSame('-80.00', CurrentAccount::query()->whereNotNull('customer_id')->sole()->balance);
            // 4 fatura x 120 (KDV dahil) borç − 16 x 2 ödeme.
            $this->assertSame('-448.00', CurrentAccount::query()->whereNotNull('supplier_id')->sole()->balance);
        });
        $this->assertReconciled();
    }

    /**
     * Aynı müşteriye 100 TL'lik tek satırla açılmış, işlemdeki servisler.
     *
     * @return list<int>
     */
    private function services(int $count): array
    {
        return $this->db(function () use ($count): array {
            $actor = Employee::query()->firstOrFail();
            $branch = Branch::query()->firstOrFail();
            $customer = app(CustomerService::class)->create(['type' => 'individual', 'first_name' => 'Paralel', 'last_name' => 'Müşteri', 'phone' => '05321234567'], $actor);
            $ids = [];

            for ($i = 1; $i <= $count; $i++) {
                $order = app(ServiceIntake::class)->open(['customer_id' => $customer->id, 'new_vehicle' => ['plate' => "34PRL0{$i}", 'current_km' => 1000], 'complaint' => 'Bakım', 'priority' => 'normal'], $branch, $actor);
                app(ServiceLines::class)->add($order, ['line_type' => 'labor', 'description' => 'İşçilik', 'quantity' => '1', 'unit_price' => '100'], $actor);
                app(ServiceStateMachine::class)->transition($order, ServiceStatus::InProgress, $actor, null);
                $ids[] = $order->id;
            }

            return $ids;
        });
    }

    /** @return list<int> */
    private function purchases(int $count): array
    {
        return $this->db(function () use ($count): array {
            $actor = Employee::query()->firstOrFail();
            $supplier = app(SupplierService::class)->create(['company_name' => 'Paralel Tedarik'], $actor);
            $product = app(ProductService::class)->create(['sku' => 'PRL', 'name' => 'Paralel parça', 'unit_id' => Unit::query()->where('code', 'ADET')->value('id'), 'is_stock_tracked' => true], $actor);
            $ids = [];

            for ($i = 1; $i <= $count; $i++) {
                $ids[] = app(PurchaseService::class)->createDraft(
                    ['supplier_id' => $supplier->id, 'warehouse_id' => Warehouse::query()->value('id'), 'invoice_no' => "F-{$i}", 'invoice_date' => now()->toDateString()],
                    [['product_id' => $product->id, 'quantity' => '1', 'unit_price' => '100', 'vat_rate' => '20']],
                    $actor,
                )->id;
            }

            return $ids;
        });
    }

    private function db(\Closure $callback): mixed
    {
        return app(TenantContext::class)->run($this->tenant, $callback);
    }

    private function code(string $body): string
    {
        return '$t = '.Tenant::class.'::query()->findOrFail('.$this->tenant->id.'); app('.TenantContext::class.'::class)->run($t, function () { '
            .'$actor = '.Employee::class.'::query()->firstOrFail(); usleep(random_int(0, 30000)); '.$body.' echo "DONE", PHP_EOL; });';
    }

    /** Defterler, bakiyeler ve servis borçları mutabakat komutuyla denetlenir. */
    private function assertReconciled(): void
    {
        $exit = Artisan::call('tenant:reconcile', ['tenants' => [$this->tenant->code]]);
        $this->assertSame(0, $exit, Artisan::output());
        $this->assertSame([], $this->db(fn () => Setting::query()->where('key', 'mutabakat.son_sonuc')->sole()->value['issues']));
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
            $output = $result->errorOutput().$result->output();
            $this->assertTrue($result->successful() && str_contains($output, 'DONE'), mb_substr($output, 0, 1500));
            $outputs[] = $output;
        }

        return $outputs;
    }
}
