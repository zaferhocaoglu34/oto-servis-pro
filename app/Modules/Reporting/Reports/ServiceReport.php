<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Core\Support\Decimal;
use App\Modules\Reporting\Support\Report;
use App\Modules\Reporting\Support\ReportCard;
use App\Modules\Reporting\Support\ReportColumn;
use App\Modules\Reporting\Support\ReportFilters;
use App\Modules\Reporting\Support\ReportPeriod;
use App\Modules\Reporting\Support\ReportResult;
use App\Modules\Reporting\Support\ReportTable;
use App\Modules\Reporting\Support\ValueType;
use App\Modules\Service\Enums\LineStatus;
use App\Modules\Service\Enums\LineType;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vehicle\Support\PlateNumber;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Servis yoğunluğu ve süreleri. Danışman da açabildiği için hiçbir yerinde tutar göstermez. */
class ServiceReport implements Report
{
    private const TOP_JOBS = 20;

    public function key(): string
    {
        return 'servis';
    }

    public function title(): string
    {
        return 'Servis';
    }

    public function description(): string
    {
        return 'Açılan, teslim edilen ve iptal edilen servisler, kalış süresi, geciken işler ve en çok yapılan işler.';
    }

    public function permissions(): array
    {
        return ['rapor.servis'];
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
        $counts = ['received' => $this->perBucket($filters, 'received_at'), 'delivered' => $this->perBucket($filters, 'delivered_at'), 'cancelled' => $this->perBucket($filters, 'cancelled_at')];
        $totals = array_map(fn (array $c): string => (string) array_sum($c), $counts);
        $rows = [];

        foreach ($filters->period->buckets() as $key => $label) {
            $rows[] = ['name' => $label] + array_map(fn (array $c): string => (string) ($c[$key] ?? 0), $counts);
        }

        $times = $this->within($filters, 'delivered_at')
            ->selectRaw('AVG(TIMESTAMPDIFF(MINUTE, received_at, delivered_at)) AS stay, SUM(promised_at IS NOT NULL) AS promised, SUM(COALESCE(completed_at, delivered_at) > promised_at) AS late')->first();
        $overdue = $this->overdue($filters);
        $month = $filters->period->byMonth();

        return new ReportResult([
            new ReportCard('Açılan servis', $totals['received'], ValueType::Count),
            new ReportCard('Teslim edilen', $totals['delivered'], ValueType::Count),
            new ReportCard('İptal edilen', $totals['cancelled'], ValueType::Count),
            new ReportCard('Ortalama kalış süresi', $times?->stay === null ? '' : Decimal::div((string) $times->stay, '1440', 1), ValueType::Days, 'Araç kabulden teslime kadar'),
            new ReportCard('Söz verilen tarihten geç biten', (string) ($times->late ?? 0), ValueType::Count, 'Söz tarihi yazılmış '.Decimal::forDisplay((string) ($times->promised ?? 0)).' teslim içinde'),
            new ReportCard('Şu anda geciken', (string) count($overdue), ValueType::Count, 'Söz tarihi geçmiş, henüz hazır değil'),
        ], [
            new ReportTable($month ? 'Aya göre' : 'Güne göre', [
                new ReportColumn('name', $month ? 'Ay' : 'Gün'), new ReportColumn('received', 'Açılan', ValueType::Count),
                new ReportColumn('delivered', 'Teslim edilen', ValueType::Count), new ReportColumn('cancelled', 'İptal edilen', ValueType::Count),
            ], $rows, ['name' => 'Toplam'] + $totals, chart: 'received'),
            $this->open($filters),
            new ReportTable('Şu anda geciken servisler', [
                new ReportColumn('no', 'Takip no'), new ReportColumn('plate', 'Plaka'), new ReportColumn('status', 'Durum'),
                new ReportColumn('promised', 'Söz verilen gün', ValueType::Date), new ReportColumn('late', 'Gecikme', ValueType::Days),
            ], $overdue, note: 'Bugünkü durum; seçilen dönemden bağımsızdır.', empty: 'Geciken servis yok.', linkPermission: 'servis.goruntule'),
            $this->jobs($filters),
        ]);
    }

    /** @return array<string, int> */
    private function perBucket(ReportFilters $filters, string $column): array
    {
        return $this->within($filters, $column)->selectRaw($filters->period->bucketSql($column).' AS bucket, COUNT(*) AS total')
            ->groupBy('bucket')->pluck('total', 'bucket')->map(fn ($v): int => (int) $v)->all();
    }

    private function open(ReportFilters $filters): ReportTable
    {
        $counts = $this->orders($filters)->whereIn('status', array_map(fn (ServiceStatus $s) => $s->value, ServiceStatus::open()))
            ->groupBy('status')->selectRaw('status, COUNT(*) AS total')->pluck('total', 'status');
        $rows = array_map(fn (ServiceStatus $s): array => ['name' => $s->label(), 'total' => (string) ($counts[$s->value] ?? 0)], ServiceStatus::open());

        return new ReportTable('Şu anda açık servisler', [new ReportColumn('name', 'Durum'), new ReportColumn('total', 'Servis', ValueType::Count)],
            $rows, ['name' => 'Toplam', 'total' => (string) $counts->sum()], 'Bugünkü durum; seçilen dönemden bağımsızdır.');
    }

    /** @return list<array<string, string|null>> */
    private function overdue(ReportFilters $filters): array
    {
        $now = now();
        $open = array_filter(ServiceStatus::open(), fn (ServiceStatus $s): bool => $s !== ServiceStatus::Ready);

        return $this->orders($filters)->join('vehicles as v', 'v.id', '=', 'service_orders.vehicle_id')
            ->whereIn('service_orders.status', array_map(fn (ServiceStatus $s) => $s->value, array_values($open)))->where('promised_at', '<', $now)
            ->orderBy('promised_at')->orderBy('service_orders.id')
            ->select(['service_orders.uuid', 'service_orders.tracking_no', 'service_orders.status', 'service_orders.promised_at', 'v.plate'])->get()
            ->map(function (object $r) use ($now): array {
                $promised = Carbon::parse($r->promised_at, 'UTC');

                return [
                    'url' => route('panel.services.show', ['order' => $r->uuid]), 'no' => (string) $r->tracking_no,
                    'plate' => PlateNumber::format((string) $r->plate), 'status' => ServiceStatus::from($r->status)->label(),
                    'promised' => $promised->copy()->timezone(ReportPeriod::TIMEZONE)->toDateString(),
                    'late' => Decimal::div((string) (int) $promised->diffInMinutes($now), '1440', 1),
                ];
            })->all();
    }

    private function jobs(ReportFilters $filters): ReportTable
    {
        $rows = $this->within($filters, 'delivered_at')->join('service_order_items as i', 'i.service_order_id', '=', 'service_orders.id')
            ->leftJoin('labor_definitions as d', 'd.id', '=', 'i.labor_definition_id')
            ->where('i.line_type', LineType::Labor->value)->where('i.status', LineStatus::Approved->value)
            ->selectRaw('COALESCE(d.name, i.description) AS job, COUNT(*) AS total')->groupBy('job')
            ->orderByDesc('total')->orderBy('job')->limit(self::TOP_JOBS)->get()
            ->map(fn (object $r): array => ['name' => (string) $r->job, 'total' => (string) $r->total])->all();

        return new ReportTable('En çok yapılan işler', [new ReportColumn('name', 'İşçilik'), new ReportColumn('total', 'Kez', ValueType::Count)],
            $rows, note: 'Dönemde teslim edilen servislerdeki işçilikler, ilk '.self::TOP_JOBS.'.');
    }

    private function within(ReportFilters $filters, string $column): Builder
    {
        return $this->orders($filters)->where('service_orders.'.$column, '>=', $filters->period->start())->where('service_orders.'.$column, '<', $filters->period->end());
    }

    private function orders(ReportFilters $filters): Builder
    {
        return $filters->branches(DB::connection(TenantContext::CONNECTION)->table('service_orders'), 'service_orders.branch_id');
    }
}
