<?php

namespace App\Modules\Accounting\Support;

use App\Modules\Core\Enums\SettingType;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\Decimal;
use App\Modules\Core\Support\Money;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Mutabakat: önbellek bakiyelerini defter toplamlarıyla karşılaştırır. Yalnız okur ve raporlar; fark hatanın
 * belirtisidir, kendiliğinden düzeltilmez. Her denetim tek sorgudur, bu yüzden çalışan işletmede de tutarlı okur.
 */
class Reconciliation
{
    /** Denetim başına raporlanacak en çok fark. */
    private const LIMIT = 20;

    public function __construct(
        private readonly TenantSettings $settings,
        private readonly ActivityLogger $activity,
    ) {}

    /** @return list<string> */
    public function run(string $tenantCode): array
    {
        $issues = $this->issues();
        $this->settings->set(TenantSettings::RECONCILIATION, ['checked_at' => now()->toIso8601String(), 'issues' => $issues], SettingType::Json, null);

        if ($issues !== []) {
            $this->activity->log('accounting.reconciliation_failed', null, null, ['issues' => $issues]);
            Log::warning('Mutabakat farkı', ['tenant' => $tenantCode, 'count' => count($issues)]);
        }

        return $issues;
    }

    /** @return list<string> */
    private function issues(): array
    {
        $issues = [];

        foreach ($this->select('SELECT p.sku, w.name, s.quantity AS recorded, COALESCE(SUM(m.quantity), 0) AS actual
            FROM product_stocks s JOIN products p ON p.id = s.product_id JOIN warehouses w ON w.id = s.warehouse_id
            LEFT JOIN stock_movements m ON m.product_id = s.product_id AND m.warehouse_id = s.warehouse_id
            GROUP BY s.product_id, s.warehouse_id, p.sku, w.name, s.quantity HAVING s.quantity <> COALESCE(SUM(m.quantity), 0)') as $r) {
            $issues[] = "Stok {$r->sku} ({$r->name}): kayıtlı ".Decimal::forDisplay((string) $r->recorded).', hareketler '.Decimal::forDisplay((string) $r->actual);
        }

        foreach ($this->select('SELECT a.code, a.balance AS recorded, COALESCE(SUM(t.debit - t.credit), 0) AS actual
            FROM current_accounts a LEFT JOIN account_transactions t ON t.current_account_id = a.id
            GROUP BY a.id, a.code, a.balance HAVING a.balance <> COALESCE(SUM(t.debit - t.credit), 0)') as $r) {
            $issues[] = "Cari hesap {$r->code}: ".$this->difference($r);
        }

        foreach ($this->select('SELECT a.name, a.balance AS recorded, COALESCE(SUM(m.amount), 0) AS actual
            FROM cash_accounts a LEFT JOIN cash_movements m ON m.cash_account_id = a.id
            GROUP BY a.id, a.name, a.balance HAVING a.balance <> COALESCE(SUM(m.amount), 0)') as $r) {
            $issues[] = "Kasa/banka {$r->name}: ".$this->difference($r);
        }

        foreach ($this->select("SELECT o.tracking_no, o.grand_total AS recorded, COALESCE(SUM(i.line_total), 0) AS actual
            FROM service_orders o LEFT JOIN service_order_items i ON i.service_order_id = o.id AND i.status <> 'cancelled'
            GROUP BY o.id, o.tracking_no, o.grand_total HAVING o.grand_total <> COALESCE(SUM(i.line_total), 0)") as $r) {
            $issues[] = "Servis {$r->tracking_no} toplamı: ".$this->difference($r);
        }

        // Kapalı servisin cari borcu genel toplamına, kapanmamış veya iptal servisinki sıfıra eşit olmalıdır.
        // Revizyonu süren serviste eski borç kasıtlı olarak durduğundan denetlenmez.
        foreach ($this->select("SELECT o.tracking_no, IF(o.closed_at IS NULL, 0, o.grand_total) AS recorded, COALESCE(SUM(t.debit - t.credit), 0) AS actual
            FROM service_orders o LEFT JOIN account_transactions t ON t.source_type = 'service_order' AND t.source_id = o.id
            WHERE o.closed_at IS NULL OR o.is_locked = 1
            GROUP BY o.id, o.tracking_no, o.closed_at, o.grand_total HAVING IF(o.closed_at IS NULL, 0, o.grand_total) <> COALESCE(SUM(t.debit - t.credit), 0)") as $r) {
            $issues[] = "Servis {$r->tracking_no} cari borcu: ".$this->difference($r);
        }

        return $issues;
    }

    /** @return list<object> */
    private function select(string $sql): array
    {
        return DB::connection(TenantContext::CONNECTION)->select($sql.' LIMIT '.self::LIMIT);
    }

    private function difference(object $row): string
    {
        return 'kayıtlı '.Money::format((string) $row->recorded).', hareketler '.Money::format((string) $row->actual);
    }
}
