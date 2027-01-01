<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Core\Support\Decimal;
use App\Modules\Core\Support\Money;
use App\Modules\Reporting\Support\Report;
use App\Modules\Reporting\Support\ReportCard;
use App\Modules\Reporting\Support\ReportColumn;
use App\Modules\Reporting\Support\ReportFilters;
use App\Modules\Reporting\Support\ReportPeriod;
use App\Modules\Reporting\Support\ReportResult;
use App\Modules\Reporting\Support\ReportTable;
use App\Modules\Reporting\Support\RevenueFigures;
use App\Modules\Reporting\Support\ValueType;
use App\Modules\Service\Enums\LineType;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** Ciro ve kâr: kapanan servislerin tutarı. Maliyet ve kâr yalnız maliyet.goruntule izniyle eklenir. */
class RevenueReport implements Report
{
    private const FIELDS = ['services', 'discount', 'net', 'vat', 'gross', 'cost', 'profit', 'unknown'];

    public function __construct(private readonly RevenueFigures $figures) {}

    public function key(): string
    {
        return 'ciro';
    }

    public function title(): string
    {
        return 'Ciro ve kâr';
    }

    public function description(): string
    {
        return 'Kapanan servislerin tutarı: gün veya ay, şube, müşteri, satır türü ve KDV oranına göre.';
    }

    public function permissions(): array
    {
        return ['rapor.finans'];
    }

    public function usesPeriod(): bool
    {
        return true;
    }

    public function usesBranch(): bool
    {
        return true;
    }

    public function build(ReportFilters $filters): ReportResult
    {
        $db = DB::connection(TenantContext::CONNECTION);
        $byType = $this->figures->groupedBy($filters, 'i.line_type');
        $sum = self::sum($byType);
        $services = (string) $this->figures->orders($filters)->count();
        $sum['services'] = $services;
        $previous = $filters->withPeriod($filters->period->previous());
        $previousNet = $this->figures->net($previous);
        $change = RevenueFigures::change($sum['net'], $previousNet);

        $cards = [
            new ReportCard('Ciro (KDV hariç)', $sum['net'], ValueType::Money, 'KDV dahil '.Money::format($sum['gross'])),
            new ReportCard('Önceki döneme göre', $change ?? '', ValueType::Percent, $previous->period->label().': '.Money::format($previousNet)),
            new ReportCard('Kapanan servis', $services, ValueType::Count, $services === '0' ? null : 'Ortalama '.Money::format(Decimal::div($sum['net'], $services, 2))),
            new ReportCard('İndirim (KDV dahil)', $sum['discount']),
        ];
        $notes = ['Ciro servisin kapandığı güne yazılır. Sonradan revize edilen servisin yeni tutarı da ilk kapandığı günde görünür.'];

        if ($filters->seesCost) {
            $known = Decimal::sub($sum['net'], $sum['unknown'], 2);
            $cards[] = new ReportCard('Brüt kâr', $sum['profit'], ValueType::Money, Decimal::cmp($known, '0') > 0 ? 'Maliyeti bilinen satışın '.ValueType::Percent->format(Decimal::round(Decimal::div(Decimal::mul($sum['profit'], '100', 6), $known, 6), 1)).' kadarı' : null);
            $cards[] = new ReportCard('Maliyeti bilinmeyen satış', $sum['unknown'], ValueType::Money, 'Kâra katılmadı');
            $notes[] = 'Brüt kâr, KDV hariç satıştan parçanın stok çıkış maliyeti düşülerek bulunur. Maaş, kira ve diğer giderler düşülmez. Maliyeti kayıtlı olmayan dış hizmet ve parçalar kâra katılmaz.';
        }

        $revised = $this->revised($filters);
        $open = count(array_filter($revised, fn (array $r): bool => $r['state'] !== null));

        if ($open > 0) {
            $notes[] = "{$open} servisin revizyonu sürüyor; tutarı değişebilir ve cari hesaptaki borcuyla henüz aynı olmayabilir.";
        }

        $legacy = $filters->branches($db->table('service_orders'), 'branch_id')->where('status', ServiceStatus::Delivered->value)->whereNull('closed_at')
            ->where('delivered_at', '>=', $filters->period->start())->where('delivered_at', '<', $filters->period->end())->count();

        if ($legacy > 0) {
            $notes[] = "{$legacy} servis fiyatlandırılıp kapatılmadan teslim edilmiş; ciroya girmez.";
        }

        $tables = [$this->byTime($filters, $sum)];

        if ($filters->branchIds === null || count($filters->branchIds) > 1) {
            $tables[] = $this->named($filters, 'Şubeye göre', 'Şube', 'o.branch_id', $db->table('branches')->pluck('name', 'id')->all(), $sum);
        }

        $labels = array_combine(array_map(fn (LineType $t) => $t->value, LineType::cases()), array_map(fn (LineType $t) => $t->label(), LineType::cases()));
        $tables[] = $this->table($filters, 'İşçilik, parça ve dış hizmet', 'Tür', array_map(
            fn (string $type): array => ['name' => $labels[$type] ?? $type] + $byType[$type], array_map('strval', array_keys($byType))), $sum);

        $rates = [];
        foreach ($this->figures->groupedBy($filters, 'i.vat_rate') as $rate => $row) {
            $rates[] = ['name' => '%'.Decimal::forDisplay((string) $rate)] + $row;
        }
        $tables[] = new ReportTable('KDV oranına göre', [
            new ReportColumn('name', 'KDV oranı'), new ReportColumn('net', 'KDV hariç', ValueType::Money),
            new ReportColumn('vat', 'KDV', ValueType::Money), new ReportColumn('gross', 'KDV dahil', ValueType::Money),
        ], $rates, ['name' => 'Toplam'] + $sum, 'Servis fişi mali belge değildir; bu tablo KDV beyanı yerine geçmez.');

        $tables[] = $this->named($filters, 'Müşteriye göre', 'Müşteri', 'o.customer_id', null, $sum);

        if ($revised !== []) {
            $tables[] = new ReportTable('Revize edilen servisler', [
                new ReportColumn('no', 'Takip no'), new ReportColumn('closed', 'Kapanış', ValueType::Date),
                new ReportColumn('revision', 'Revizyon', ValueType::Count), new ReportColumn('state', 'Durum'),
                new ReportColumn('gross', 'Güncel tutar (KDV dahil)', ValueType::Money),
            ], $revised, linkPermission: 'servis.goruntule');
        }

        return new ReportResult($cards, $tables, $notes);
    }

    /** @param  array<string, string>  $sum */
    private function byTime(ReportFilters $filters, array $sum): ReportTable
    {
        $data = $this->figures->groupedBy($filters, $filters->period->bucketSql('o.closed_at'));
        $zero = array_fill_keys(self::FIELDS, '0');
        $rows = [];

        foreach ($filters->period->buckets() as $key => $label) {
            $rows[] = ['name' => $label] + ($data[$key] ?? $zero);
        }

        $month = $filters->period->byMonth();

        return $this->table($filters, $month ? 'Aya göre' : 'Güne göre', $month ? 'Ay' : 'Gün', $rows, $sum, 'net');
    }

    /**
     * @param  literal-string  $group
     * @param  array<int|string, string>|null  $names  null: müşteri adları
     * @param  array<string, string>  $sum
     */
    private function named(ReportFilters $filters, string $title, string $label, string $group, ?array $names, array $sum): ReportTable
    {
        $data = $this->figures->groupedBy($filters, $group);

        if ($names === null) {
            $names = [];
            foreach (array_chunk(array_keys($data), 5000) as $ids) {
                $names += DB::connection(TenantContext::CONNECTION)->table('customers')->whereIn('id', $ids)->pluck('display_name', 'id')->all();
            }
        }

        uasort($data, fn (array $a, array $b): int => Decimal::cmp($b['net'], $a['net']));
        $rows = [];

        foreach ($data as $id => $row) {
            $rows[] = ['name' => (string) ($names[$id] ?? '—')] + $row;
        }

        return $this->table($filters, $title, $label, $rows, $sum);
    }

    /**
     * @param  list<array<string, string|null>>  $rows
     * @param  array<string, string>  $sum
     */
    private function table(ReportFilters $filters, string $title, string $label, array $rows, array $sum, ?string $chart = null): ReportTable
    {
        $columns = [
            new ReportColumn('name', $label),
            new ReportColumn('services', 'Servis', ValueType::Count),
            new ReportColumn('discount', 'İndirim', ValueType::Money),
            new ReportColumn('net', 'Ciro (KDV hariç)', ValueType::Money),
            new ReportColumn('gross', 'KDV dahil', ValueType::Money),
        ];

        if ($filters->seesCost) {
            array_push($columns,
                new ReportColumn('cost', 'Parça maliyeti', ValueType::Money),
                new ReportColumn('profit', 'Brüt kâr', ValueType::Money),
                new ReportColumn('unknown', 'Maliyeti bilinmeyen satış', ValueType::Money));
        } else {
            $rows = array_map(fn (array $r): array => array_diff_key($r, ['cost' => 1, 'profit' => 1, 'unknown' => 1]), $rows);
            $sum = array_diff_key($sum, ['cost' => 1, 'profit' => 1, 'unknown' => 1]);
        }

        return new ReportTable($title, $columns, $rows, ['name' => 'Toplam'] + $sum, chart: $chart);
    }

    /** @return list<array<string, string|null>> */
    private function revised(ReportFilters $filters): array
    {
        $day = ReportPeriod::daySql('o.closed_at');

        return $this->figures->orders($filters)->where('o.revision_no', '>', 0)->orderBy('o.closed_at')->orderBy('o.id')
            ->selectRaw("o.uuid, o.tracking_no, o.revision_no, o.is_locked, o.grand_total, {$day} AS closed")->get()
            ->map(fn (object $r): array => [
                'url' => route('panel.services.show', ['order' => $r->uuid]),
                'no' => (string) $r->tracking_no, 'closed' => (string) $r->closed, 'revision' => (string) $r->revision_no,
                'state' => (bool) $r->is_locked ? null : 'Revizyon sürüyor', 'gross' => (string) $r->grand_total,
            ])->all();
    }

    /**
     * @param  array<string, array<string, string>>  $rows
     * @return array<string, string>
     */
    private static function sum(array $rows): array
    {
        $sum = array_fill_keys(self::FIELDS, '0.00');

        foreach ($rows as $row) {
            foreach (self::FIELDS as $field) {
                $sum[$field] = Decimal::add($sum[$field], $row[$field], 2);
            }
        }

        return $sum;
    }
}
