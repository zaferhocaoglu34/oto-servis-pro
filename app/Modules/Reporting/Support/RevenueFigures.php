<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Core\Support\Decimal;
use App\Modules\Service\Enums\LineStatus;
use App\Modules\Service\Enums\LineType;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Ciro ve brüt kârın tek kaynağı. Ciro, servisin kapandığı güne yazılır ve iptal edilmemiş satırların toplamıdır.
 * Brüt kâr = maliyeti bilinen satış − çıkış maliyeti. İşçiliğin maliyeti yoktur (sıfır sayılır); maliyeti kayıtlı
 * olmayan parça ve dış hizmet kâra katılmaz, `unknown` olarak ayrı döner.
 */
class RevenueFigures
{
    /** Dönemde kapanan servisler (o = service_orders). */
    public function orders(ReportFilters $filters): Builder
    {
        $query = DB::connection(TenantContext::CONNECTION)->table('service_orders as o')
            ->where('o.closed_at', '>=', $filters->period->start())
            ->where('o.closed_at', '<', $filters->period->end())
            ->where('o.status', '!=', ServiceStatus::Cancelled->value);

        return $filters->branches($query, 'o.branch_id');
    }

    /** Kapanan servislerin iptal edilmemiş satırları (i = service_order_items). */
    public function lines(ReportFilters $filters): Builder
    {
        return $this->orders($filters)->join('service_order_items as i', 'i.service_order_id', '=', 'o.id')
            ->where('i.status', '!=', LineStatus::Cancelled->value);
    }

    /**
     * @param  literal-string  $group  Gruplama ifadesi; yalnız koddan gelir
     * @return array<string, array{net: string, vat: string, gross: string, discount: string, cost: string, profit: string, unknown: string, services: string}>
     */
    public function groupedBy(ReportFilters $filters, string $group): array
    {
        $known = "(i.line_type = '".LineType::Labor->value."' OR i.unit_cost > 0)";
        $cost = 'CASE WHEN i.unit_cost > 0 THEN ROUND(i.quantity * i.unit_cost, 2) ELSE 0 END';
        $result = [];

        foreach ($this->lines($filters)->selectRaw("{$group} AS bucket, SUM(i.line_subtotal) AS net, SUM(i.line_vat) AS vat, SUM(i.line_total) AS gross,
            SUM(i.discount_amount) AS discount, SUM({$cost}) AS cost,
            SUM(CASE WHEN {$known} THEN i.line_subtotal ELSE 0 END) - SUM({$cost}) AS profit,
            SUM(CASE WHEN {$known} THEN 0 ELSE i.line_subtotal END) AS unknown_net, COUNT(DISTINCT o.id) AS services")
            ->groupBy('bucket')->orderBy('bucket')->get() as $row) {
            $result[(string) $row->bucket] = [
                'net' => (string) $row->net, 'vat' => (string) $row->vat, 'gross' => (string) $row->gross,
                'discount' => (string) $row->discount, 'cost' => (string) $row->cost, 'profit' => (string) $row->profit,
                'unknown' => (string) $row->unknown_net, 'services' => (string) $row->services,
            ];
        }

        return $result;
    }

    public function net(ReportFilters $filters): string
    {
        return Decimal::round((string) ($this->orders($filters)->selectRaw('SUM(o.grand_total - o.vat_total) AS net')->value('net') ?? '0'), 2);
    }

    /** @return array<string, string> Dönem dilimi => KDV hariç ciro; boş dilimler sıfır */
    public function trend(ReportFilters $filters): array
    {
        $bucket = $filters->period->bucketSql('o.closed_at');
        $rows = $this->orders($filters)->selectRaw("{$bucket} AS bucket, SUM(o.grand_total - o.vat_total) AS net")->groupBy('bucket')->pluck('net', 'bucket');

        return array_map('strval', array_replace(array_fill_keys(array_keys($filters->period->buckets()), '0.00'), $rows->all()));
    }

    /** Önceki döneme göre yüzde değişim; önceki dönem boşsa null. */
    public static function change(string $current, string $previous): ?string
    {
        return Decimal::cmp($previous, '0') <= 0 ? null
            : Decimal::round(Decimal::div(Decimal::mul(Decimal::sub($current, $previous, 2), '100', 6), $previous, 6), 1);
    }
}
