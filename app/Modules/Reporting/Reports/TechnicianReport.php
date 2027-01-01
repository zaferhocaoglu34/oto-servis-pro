<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Core\Support\Decimal;
use App\Modules\Reporting\Support\Report;
use App\Modules\Reporting\Support\ReportCard;
use App\Modules\Reporting\Support\ReportColumn;
use App\Modules\Reporting\Support\ReportFilters;
use App\Modules\Reporting\Support\ReportResult;
use App\Modules\Reporting\Support\ReportTable;
use App\Modules\Reporting\Support\RevenueFigures;
use App\Modules\Reporting\Support\ValueType;
use App\Modules\Service\Enums\LineType;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** Teknisyen başına iş: dönemde kapanan servislerdeki işçilik satırları. Çalışma saati tutulmadığı için gösterilmez. */
class TechnicianReport implements Report
{
    public function __construct(private readonly RevenueFigures $figures) {}

    public function key(): string
    {
        return 'teknisyen';
    }

    public function title(): string
    {
        return 'Teknisyen';
    }

    public function description(): string
    {
        return 'Teknisyen başına servis sayısı, işçilik satırı ve işçilik tutarı.';
    }

    public function permissions(): array
    {
        return ['rapor.servis', 'personel.yonet'];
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
        $names = DB::connection(TenantContext::CONNECTION)->table('employees')->selectRaw("id, TRIM(CONCAT(first_name, ' ', last_name)) AS name")->pluck('name', 'id');
        $lines = fn () => $this->figures->lines($filters)->where('i.line_type', LineType::Labor->value);
        $rows = [];
        [$count, $net] = ['0', '0.00'];

        foreach ($lines()->groupBy('i.technician_id')->orderByDesc('net')->orderBy('i.technician_id')
            ->selectRaw('i.technician_id, COUNT(DISTINCT o.id) AS services, COUNT(*) AS line_count, SUM(i.line_subtotal) AS net')->get() as $r) {
            $rows[] = ['name' => $r->technician_id === null ? 'Atanmamış' : (string) ($names[$r->technician_id] ?? '—'), 'services' => (string) $r->services, 'lines' => (string) $r->line_count, 'net' => (string) $r->net];
            $count = Decimal::add($count, (string) $r->line_count, 0);
            $net = Decimal::add($net, (string) $r->net, 2);
        }

        $services = (string) $lines()->distinct()->count('o.id');

        return new ReportResult([
            new ReportCard('İşçiliği olan servis', $services, ValueType::Count),
            new ReportCard('İşçilik satırı', $count, ValueType::Count),
            new ReportCard('İşçilik tutarı (KDV hariç)', $net),
        ], [
            new ReportTable('Teknisyene göre', [
                new ReportColumn('name', 'Teknisyen'), new ReportColumn('services', 'Servis', ValueType::Count),
                new ReportColumn('lines', 'İşçilik satırı', ValueType::Count), new ReportColumn('net', 'İşçilik tutarı (KDV hariç)', ValueType::Money),
            ], $rows, ['name' => 'Toplam', 'services' => $services, 'lines' => $count, 'net' => $net],
                'Aynı serviste birden çok teknisyen çalıştıysa servis her birinde sayılır, toplamda bir kez yazılır.'),
        ], ['Dönemde kapanan servislerdeki işçilikler sayılır; tutar servisin kapandığı güne yazılır. Toplam, Ciro ve kâr raporundaki işçilik tutarıyla aynıdır.']);
    }
}
