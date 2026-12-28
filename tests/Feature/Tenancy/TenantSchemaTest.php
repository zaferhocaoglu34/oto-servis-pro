<?php

namespace Tests\Feature\Tenancy;

use App\Modules\Platform\Enums\MigrationStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Models\TenantDatabaseConnection;
use App\Modules\Tenancy\Support\TenantMigrator;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\InteractsWithTenantDatabases;
use Tests\TestCase;

class TenantSchemaTest extends TestCase
{
    use InteractsWithTenantDatabases;
    use RefreshDatabase;

    /** Onaylı alan listesindeki 44 tablo. */
    private const TABLES = [
        // Çekirdek (14)
        'branches', 'employees', 'branch_employee', 'roles', 'permissions', 'role_has_permissions',
        'model_has_roles', 'model_has_permissions', 'settings', 'number_sequences', 'activity_log',
        'documents', 'custom_field_definitions', 'custom_field_values',
        // Müşteri ve araç (6)
        'customers', 'vehicle_brands', 'vehicle_models', 'vehicles', 'vehicle_ownerships', 'vehicle_km_logs',
        // Servis (9; takip bağlantısı Aşama 9'da eklendi)
        'labor_categories', 'labor_definitions', 'service_orders', 'service_order_items',
        'service_order_status_history', 'service_inspections', 'service_approvals', 'appointments',
        'service_tracking_links',
        // Stok (13; transfer tabloları Aşama 7'de eklendi)
        'units', 'product_categories', 'products', 'warehouses', 'product_stocks', 'stock_movements',
        'suppliers', 'purchase_invoices', 'purchase_invoice_items', 'stock_counts', 'stock_count_items',
        'stock_transfers', 'stock_transfer_items',
        // Cari ve kasa (5)
        'current_accounts', 'account_transactions', 'cash_accounts', 'payments', 'cash_movements',
    ];

    private TenantContext $context;

    protected function setUp(): void
    {
        parent::setUp();

        $this->context = app(TenantContext::class);
    }

    public function test_schema_installs_rolls_back_completely_and_reinstalls(): void
    {
        $tenant = $this->createTenantWithDatabase();
        $migrator = app(TenantMigrator::class);

        $applied = $migrator->migrate($tenant);
        $this->assertCount(11, $applied);
        $this->assertEqualsCanonicalizing([...self::TABLES, 'migrations'], $this->tables($tenant));

        $record = TenantDatabaseConnection::query()->where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame(MigrationStatus::UpToDate, $record->migration_status);
        $this->assertSame('2026_12_28_100000_create_service_tracking_links_table', $record->schema_version);
        $this->assertNotNull($record->migrated_at);

        $this->assertSame([], $migrator->migrate($tenant), 'İkinci çalıştırmada uygulanacak migration kalmamalı.');

        $this->assertCount(11, $migrator->reset($tenant));
        $this->assertSame(['migrations'], $this->tables($tenant));
        $this->assertSame([], $this->triggers($tenant), 'Geri almada tetikleyiciler de silinmeli.');
        $this->assertSame(MigrationStatus::Pending, $record->fresh()->migration_status);

        $this->assertCount(11, $migrator->migrate($tenant));
        $this->assertCount(48, $this->tables($tenant));
    }

    public function test_failed_migration_is_recorded_on_the_master_connection_record(): void
    {
        $tenant = $this->createTenantWithDatabase();
        $databaseName = $this->tenantDatabaseName($tenant);

        // Tablolardan birini önceden oluşturarak migration'ı kasıtlı olarak bozuyoruz.
        $this->tenantAdminConnection()->statement("CREATE TABLE `{$databaseName}`.`units` (id INT)");

        $this->assertThrows(fn () => app(TenantMigrator::class)->migrate($tenant), QueryException::class);

        $record = TenantDatabaseConnection::query()->where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame(MigrationStatus::Failed, $record->migration_status);
        $this->assertStringContainsString('units', $record->last_migration_error);
        $this->assertStringNotContainsString((string) config('database.connections.master.password').'@', $record->last_migration_error);
        $this->assertFalse($this->context->check());
    }

    public function test_all_tables_use_innodb_turkish_collation_and_no_floating_point_columns(): void
    {
        $tenant = $this->createTenantWithDatabase(migrate: true);
        $database = $this->tenantDatabaseName($tenant);
        $admin = $this->tenantAdminConnection();

        $tables = $admin->select(
            'SELECT table_name AS name, engine AS engine_name, table_collation AS collation_name FROM information_schema.tables WHERE table_schema = ?',
            [$database],
        );

        foreach ($tables as $table) {
            $this->assertSame('InnoDB', $table->engine_name, $table->name);
            $this->assertSame('utf8mb4_tr_0900_ai_ci', $table->collation_name, $table->name);
        }

        $floats = $admin->select(
            "SELECT table_name AS t, column_name AS c FROM information_schema.columns WHERE table_schema = ? AND data_type IN ('float', 'double', 'real')",
            [$database],
        );
        $this->assertSame([], $floats, 'Para ve miktar alanlarında float/double kullanılamaz.');

        $money = $admin->selectOne(
            'SELECT numeric_precision AS p, numeric_scale AS s FROM information_schema.columns WHERE table_schema = ? AND table_name = ? AND column_name = ?',
            [$database, 'service_orders', 'grand_total'],
        );
        $this->assertSame([14, 2], [(int) $money->p, (int) $money->s]);

        $quantity = $admin->selectOne(
            'SELECT numeric_precision AS p, numeric_scale AS s FROM information_schema.columns WHERE table_schema = ? AND table_name = ? AND column_name = ?',
            [$database, 'stock_movements', 'quantity'],
        );
        $this->assertSame([12, 3], [(int) $quantity->p, (int) $quantity->s]);
    }

    public function test_ledger_tables_reject_update_and_delete_at_database_level(): void
    {
        $tenant = $this->createTenantWithDatabase(migrate: true);
        $this->context->initialize($tenant);
        $db = DB::connection('tenant');
        $now = now();

        $branchId = $db->table('branches')->insertGetId(['code' => 'MRK', 'name' => 'Merkez', 'created_at' => $now, 'updated_at' => $now]);
        $warehouseId = $db->table('warehouses')->insertGetId(['branch_id' => $branchId, 'code' => 'D1', 'name' => 'Ana depo', 'created_at' => $now, 'updated_at' => $now]);
        $unitId = $db->table('units')->insertGetId(['code' => 'ADET', 'name' => 'Adet', 'created_at' => $now, 'updated_at' => $now]);
        $productId = $db->table('products')->insertGetId([
            'uuid' => (string) Str::uuid7(), 'sku' => 'P1', 'name' => 'Yağ filtresi', 'unit_id' => $unitId,
            'vat_rate' => 20, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $customerId = $db->table('customers')->insertGetId([
            'uuid' => (string) Str::uuid7(), 'customer_no' => 'M000001', 'type' => 'individual',
            'display_name' => 'Ali Veli', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $accountId = $db->table('current_accounts')->insertGetId([
            'code' => 'C000001', 'account_type' => 'customer', 'customer_id' => $customerId, 'name' => 'Ali Veli',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $cashId = $db->table('cash_accounts')->insertGetId([
            'branch_id' => $branchId, 'account_type' => 'cash', 'name' => 'Merkez kasa', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $serviceId = $db->table('service_orders')->insertGetId([
            'uuid' => (string) Str::uuid7(), 'tracking_no' => 'S2026-000001', 'branch_id' => $branchId,
            'customer_id' => $customerId,
            'vehicle_id' => $db->table('vehicles')->insertGetId([
                'uuid' => (string) Str::uuid7(), 'plate' => '34ABC123', 'customer_id' => $customerId,
                'created_at' => $now, 'updated_at' => $now,
            ]),
            'status' => 'received', 'complaint' => 'Periyodik bakım', 'received_at' => $now,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        $ledgers = [
            'stock_movements' => [
                'product_id' => $productId, 'warehouse_id' => $warehouseId, 'movement_type' => 'opening',
                'quantity' => 5, 'unit_cost' => 100, 'total_cost' => 500, 'balance_after' => 5,
                'average_cost_after' => 100, 'created_at' => $now,
            ],
            'account_transactions' => [
                'current_account_id' => $accountId, 'transaction_date' => $now, 'transaction_type' => 'service_charge',
                'debit' => 1500, 'credit' => 0, 'balance_after' => 1500, 'created_at' => $now,
            ],
            'cash_movements' => [
                'cash_account_id' => $cashId, 'movement_type' => 'payment_in', 'movement_date' => $now, 'amount' => 1500,
                'balance_after' => 1500, 'created_at' => $now,
            ],
            'service_order_status_history' => [
                'service_order_id' => $serviceId, 'to_status' => 'received', 'created_at' => $now,
            ],
            'activity_log' => [
                'event' => 'test', 'created_at' => $now,
            ],
        ];

        foreach ($ledgers as $table => $row) {
            $id = $db->table($table)->insertGetId($row);

            $this->assertThrows(
                fn () => $db->table($table)->where('id', $id)->update(['created_at' => $now->copy()->addMinute()]),
                QueryException::class,
                "{$table} kayitlari degistirilemez",
            );
            $this->assertThrows(
                fn () => $db->table($table)->where('id', $id)->delete(),
                QueryException::class,
                "{$table} kayitlari silinemez",
            );
            $this->assertSame(1, $db->table($table)->count(), $table);
        }
    }

    public function test_account_and_payment_rules_are_enforced_by_the_database(): void
    {
        $tenant = $this->createTenantWithDatabase(migrate: true);
        $this->context->initialize($tenant);
        $db = DB::connection('tenant');
        $now = now();

        // "Müşteri" tipli cari hesap müşteri kartı olmadan açılamaz.
        $this->assertThrows(
            fn () => $db->table('current_accounts')->insert([
                'code' => 'C1', 'account_type' => 'customer', 'name' => 'Sahipsiz', 'created_at' => $now, 'updated_at' => $now,
            ]),
            QueryException::class,
            'hesap tipi ile bagli kart uyusmuyor',
        );

        $accountId = $db->table('current_accounts')->insertGetId([
            'code' => 'C2', 'account_type' => 'other', 'name' => 'Diğer', 'created_at' => $now, 'updated_at' => $now,
        ]);

        // Bir cari harekette borç ve alacak aynı anda dolu olamaz, ikisi birden sıfır da olamaz.
        foreach ([[100, 100], [0, 0], [-5, 0]] as [$debit, $credit]) {
            $this->assertThrows(
                fn () => $db->table('account_transactions')->insert([
                    'current_account_id' => $accountId, 'transaction_date' => $now, 'transaction_type' => 'adjustment',
                    'debit' => $debit, 'credit' => $credit, 'balance_after' => 0, 'created_at' => $now,
                ]),
                QueryException::class,
            );
        }
    }

    public function test_deleted_vehicle_plate_can_be_registered_again_but_active_plate_cannot(): void
    {
        $tenant = $this->createTenantWithDatabase(migrate: true);
        $this->context->initialize($tenant);
        $db = DB::connection('tenant');
        $now = now();

        $customerId = $db->table('customers')->insertGetId([
            'uuid' => (string) Str::uuid7(), 'customer_no' => 'M1', 'type' => 'individual',
            'display_name' => 'Ayşe Yılmaz', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $vehicle = fn () => $db->table('vehicles')->insertGetId([
            'uuid' => (string) Str::uuid7(), 'plate' => '06XYZ789', 'customer_id' => $customerId,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        $firstId = $vehicle();
        $this->assertThrows($vehicle, QueryException::class, 'Duplicate entry');

        $db->table('vehicles')->where('id', $firstId)->update(['deleted_at' => $now]);
        $vehicle();

        $this->assertSame(2, $db->table('vehicles')->where('plate', '06XYZ789')->count());
    }

    public function test_only_one_default_branch_is_allowed(): void
    {
        $tenant = $this->createTenantWithDatabase(migrate: true);
        $this->context->initialize($tenant);
        $db = DB::connection('tenant');
        $now = now();

        $db->table('branches')->insert(['code' => 'B1', 'name' => 'Merkez', 'is_default' => true, 'created_at' => $now, 'updated_at' => $now]);
        $db->table('branches')->insert(['code' => 'B2', 'name' => 'Şube 2', 'is_default' => false, 'created_at' => $now, 'updated_at' => $now]);
        $db->table('branches')->insert(['code' => 'B3', 'name' => 'Şube 3', 'is_default' => false, 'created_at' => $now, 'updated_at' => $now]);

        $this->assertThrows(
            fn () => $db->table('branches')->insert(['code' => 'B4', 'name' => 'Şube 4', 'is_default' => true, 'created_at' => $now, 'updated_at' => $now]),
            QueryException::class,
            'Duplicate entry',
        );
    }

    /** @return list<string> */
    private function tables(Tenant $tenant): array
    {
        return array_map(
            fn ($row) => $row->name,
            $this->tenantAdminConnection()->select(
                'SELECT table_name AS name FROM information_schema.tables WHERE table_schema = ?',
                [$this->tenantDatabaseName($tenant)],
            ),
        );
    }

    /** @return list<string> */
    private function triggers(Tenant $tenant): array
    {
        return array_map(
            fn ($row) => $row->name,
            $this->tenantAdminConnection()->select(
                'SELECT trigger_name AS name FROM information_schema.triggers WHERE trigger_schema = ?',
                [$this->tenantDatabaseName($tenant)],
            ),
        );
    }
}
