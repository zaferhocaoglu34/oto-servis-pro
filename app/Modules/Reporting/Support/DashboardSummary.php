<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Accounting\Enums\CashMovementType;
use App\Modules\Appointment\Enums\AppointmentStatus;
use App\Modules\Appointment\Models\Appointment;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\Decimal;
use App\Modules\Panel\Http\Middleware\RequirePermission;
use App\Modules\Panel\Support\PanelAccess;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Genel bakış rakamları. Her bölüm yalnız izni olana hesaplanır (izin yoksa null) ve üst çubukta seçili şubeyi gösterir;
 * müşteri alacağı işletme genelidir. Rakamlar raporlarla aynı sınıflardan gelir.
 */
class DashboardSummary
{
    private const TREND_MONTHS = 6;

    public function __construct(private readonly RevenueFigures $figures, private readonly DebtAging $aging) {}

    /**
     * @return array{services: array<string, int>|null, statuses: list<array{status: ServiceStatus, total: int}>|null, assigned: int|null, appointments: int|null, finance: array<string, string|null>|null, trend: BarChart|null}
     */
    public function for(Employee $employee, ?Branch $branch): array
    {
        $allows = fn (string $permission): bool => RequirePermission::allows($employee, [$permission]);
        $filters = $this->filters($employee, $branch);
        $services = $allows('servis.goruntule') ? $this->services($employee, $filters) : null;
        $finance = $allows('rapor.finans') ? $this->finance($filters) : null;

        return [
            'services' => $services['counts'] ?? null,
            'statuses' => $services['statuses'] ?? null,
            'assigned' => $services === null && $allows('servis.atanan') ? $this->open($employee, $filters)->count() : null,
            'appointments' => $allows('randevu.goruntule') ? $this->appointments($filters) : null,
            'finance' => $finance,
            'trend' => $finance === null ? null : $this->trend($filters),
        ];
    }

    private function filters(Employee $employee, ?Branch $branch): ReportFilters
    {
        $ids = match (true) {
            $branch !== null => [(int) $branch->id],
            PanelAccess::seesAllBranches($employee) => null,
            default => array_values(array_map('intval', $employee->branches()->pluck('branches.id')->all())),
        };

        return new ReportFilters(ReportPeriod::currentMonth(), $ids, $branch->name ?? '');
    }

    /** @return Builder<ServiceOrder> */
    private function open(Employee $employee, ReportFilters $filters): Builder
    {
        return ServiceOrder::query()->visibleTo($employee)
            ->whereIn('status', array_map(fn (ServiceStatus $s) => $s->value, ServiceStatus::open()))
            ->when($filters->branchIds !== null, fn (Builder $q) => $q->whereIn('branch_id', $filters->branchIds ?? []));
    }

    /** @return array{counts: array<string, int>, statuses: list<array{status: ServiceStatus, total: int}>} */
    private function services(Employee $employee, ReportFilters $filters): array
    {
        $today = ReportPeriod::todayOnly();
        $rows = $this->open($employee, $filters)->toBase()->groupBy('status')
            ->selectRaw('status, COUNT(*) AS total, SUM(promised_at >= ? AND promised_at < ?) AS promised, SUM(promised_at < ?) AS overdue', [$today->start(), $today->end(), now()->format('Y-m-d H:i:s')])
            ->get()->keyBy('status');
        $ready = ServiceStatus::Ready->value;

        return [
            'counts' => [
                'open' => (int) $rows->sum('total'),
                'ready' => (int) ($rows[$ready]->total ?? 0),
                'promised' => (int) $rows->sum('promised'),
                // Teslime hazır servis gecikmiş sayılmaz; Servis raporuyla aynı kural.
                'overdue' => (int) $rows->except([$ready])->sum('overdue'),
            ],
            'statuses' => array_map(fn (ServiceStatus $s): array => ['status' => $s, 'total' => (int) ($rows[$s->value]->total ?? 0)], ServiceStatus::open()),
        ];
    }

    private function appointments(ReportFilters $filters): int
    {
        $today = ReportPeriod::todayOnly();

        return Appointment::query()->where('status', AppointmentStatus::Scheduled->value)
            ->where('starts_at', '>=', $today->start())->where('starts_at', '<', $today->end())
            ->when($filters->branchIds !== null, fn (Builder $q) => $q->whereIn('branch_id', $filters->branchIds ?? []))->count();
    }

    /** @return array<string, string|null> */
    private function finance(ReportFilters $filters): array
    {
        $today = ReportPeriod::todayOnly();
        $revenue = $this->figures->net($filters);
        $collected = $filters->branches(DB::connection(TenantContext::CONNECTION)->table('cash_accounts as k'), 'k.branch_id')
            ->join('cash_movements as m', 'm.cash_account_id', '=', 'k.id')->where('m.movement_type', CashMovementType::Collection->value)
            ->where('m.movement_date', '>=', $today->start())->where('m.movement_date', '<', $today->end())->sum('m.amount');
        [$total, $older] = ['0.00', '0.00'];

        foreach ($this->aging->receivables() as $row) {
            $total = Decimal::add($total, $row['total'], 2);
            $older = Decimal::add($older, $row['older'], 2);
        }

        return [
            'revenue' => $revenue,
            'change' => RevenueFigures::change($revenue, $this->figures->net($filters->withPeriod(ReportPeriod::lastMonthToDate()))),
            'collected' => Decimal::round((string) $collected, 2),
            'receivable' => $total,
            'receivable_old' => $older,
        ];
    }

    private function trend(ReportFilters $filters): BarChart
    {
        $period = ReportPeriod::lastMonths(self::TREND_MONTHS);
        $values = $this->figures->trend($filters->withPeriod($period));
        $points = [];

        foreach ($period->buckets() as $key => $label) {
            $points[] = [$label, $values[$key]];
        }

        return BarChart::of('KDV hariç, TL', $points, ValueType::Money);
    }
}
