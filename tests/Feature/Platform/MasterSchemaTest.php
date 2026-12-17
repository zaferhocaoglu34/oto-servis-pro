<?php

namespace Tests\Feature\Platform;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MasterSchemaTest extends TestCase
{
    use RefreshDatabase;

    /** Onaylanan şemadaki 25 uygulama tablosu. */
    private const APPLICATION_TABLES = [
        'tenants', 'database_servers', 'tenant_database_connections', 'tenant_provisioning_steps',
        'tenant_usage_stats', 'master_sequences',
        'users', 'user_tenant_memberships', 'platform_admins', 'impersonation_grants',
        'features', 'subscription_plans', 'plan_features', 'addons', 'subscriptions', 'subscription_addons',
        'payment_methods', 'payments', 'invoices', 'invoice_items',
        'registration_requests', 'support_tickets', 'support_messages', 'audit_logs', 'system_settings',
    ];

    public function test_all_approved_master_tables_exist(): void
    {
        foreach (self::APPLICATION_TABLES as $table) {
            $this->assertTrue(Schema::connection('master')->hasTable($table), "Eksik tablo: {$table}");
        }
        $this->assertCount(25, self::APPLICATION_TABLES);
    }

    public function test_tables_use_turkish_collation_and_innodb(): void
    {
        $rows = DB::connection('master')->select(
            'SELECT table_name AS name, table_collation AS collation, engine AS engine_name FROM information_schema.tables WHERE table_schema = DATABASE()'
        );

        foreach ($rows as $row) {
            $this->assertSame('utf8mb4_tr_0900_ai_ci', $row->collation, "{$row->name} karakter seti hatalı");
            $this->assertSame('InnoDB', $row->engine_name, "{$row->name} motoru hatalı");
        }
    }

    public function test_money_columns_are_decimal_not_float(): void
    {
        $floatColumns = DB::connection('master')->select(
            "SELECT table_name, column_name FROM information_schema.columns
             WHERE table_schema = DATABASE() AND data_type IN ('float', 'double')"
        );

        $this->assertSame([], $floatColumns);
    }
}
