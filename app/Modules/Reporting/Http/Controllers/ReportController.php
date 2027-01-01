<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Panel\Http\Middleware\RequirePermission;
use App\Modules\Panel\Support\PanelAccess;
use App\Modules\Reporting\Export\ExcelExport;
use App\Modules\Reporting\Export\PdfExport;
use App\Modules\Reporting\Support\Report;
use App\Modules\Reporting\Support\ReportCatalog;
use App\Modules\Reporting\Support\ReportFilters;
use App\Modules\Reporting\Support\ReportPeriod;
use App\Modules\Tenancy\Http\Middleware\IdentifyTenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * Raporlar: liste, ekran ve Excel/PDF indirme. Rapor her istekte kayıtlardan hesaplanır, saklanmaz. Şubeye bağlı
 * personel yalnız kendi şubelerini görür; başka şube istenirse 403 döner.
 */
class ReportController extends Controller
{
    private const SCREEN_ROWS = 200;

    public function __construct(private readonly ReportCatalog $catalog, private readonly ActivityLogger $activity) {}

    public function index(Request $request): View
    {
        return view('panel.reports.index', ['reports' => $this->catalog->for($this->actor($request))]);
    }

    public function show(Request $request, string $report): View|RedirectResponse
    {
        $report = $this->report($request, $report);

        try {
            $filters = $this->filters($request, $report);
        } catch (BusinessRuleViolation $e) {
            return $this->rejected($report, $e);
        }

        return view('panel.reports.show', [
            'report' => $report,
            'result' => $report->build($filters),
            'filters' => $filters,
            'branches' => $report->usesBranch() ? $this->branches($this->actor($request)) : null,
            'branchId' => $filters->branchIds !== null && $request->filled('sube') ? $filters->branchIds[0] : null,
            'presets' => ReportPeriod::presets(),
            'query' => $this->query($request, $report, $filters),
            'limit' => self::SCREEN_ROWS,
        ]);
    }

    public function download(Request $request, string $report, string $format, ExcelExport $excel, PdfExport $pdf): Response|RedirectResponse
    {
        $report = $this->report($request, $report);
        abort_unless(in_array($format, ['excel', 'pdf'], true), 404);

        try {
            $filters = $this->filters($request, $report);
        } catch (BusinessRuleViolation $e) {
            return $this->rejected($report, $e);
        }

        $result = $report->build($filters);
        $rows = $result->rowCount();

        if ($format === 'pdf' && $rows > PdfExport::MAX_ROWS) {
            return redirect()->route('panel.reports.show', ['report' => $report->key()] + $this->query($request, $report, $filters))
                ->with('warning', 'Bu raporda '.number_format($rows, 0, ',', '.').' satır var; PDF en çok '.number_format(PdfExport::MAX_ROWS, 0, ',', '.').' satır alır. Excel ile indirin veya dönemi daraltın.');
        }

        $business = (string) IdentifyTenant::tenant($request)->display_name;
        $response = $format === 'excel' ? $excel->download($report, $result, $filters, $business) : $pdf->download($report, $result, $filters, $business);

        // Dosya üretildikten sonra yazılır; müşteri adı ve tutar günlüğe girmez.
        $this->activity->log('report.exported', null, null, [
            'report' => $report->key(), 'format' => $format, 'rows' => $rows,
        ] + $this->query($request, $report, $filters));

        return $response;
    }

    private function report(Request $request, string $key): Report
    {
        $report = $this->catalog->find($key) ?? abort(404);

        if (! ReportCatalog::allows($this->actor($request), $report)) {
            $this->activity->log('auth.forbidden', null, null, ['route' => $request->route()?->getName(), 'report' => $key, 'permissions' => $report->permissions()]);
            abort(403, 'Bu raporu görme yetkiniz yok.');
        }

        return $report;
    }

    private function filters(Request $request, Report $report): ReportFilters
    {
        $employee = $this->actor($request);
        [$branchIds, $label] = $report->usesBranch() ? $this->branchScope($request, $employee) : [null, 'İşletme geneli'];

        return new ReportFilters(
            $report->usesPeriod() ? $this->period($request) : ReportPeriod::todayOnly(),
            $branchIds,
            $label,
            RequirePermission::allows($employee, ['maliyet.goruntule']),
            RequirePermission::allows($employee, ['musteri.goruntule']),
        );
    }

    private function period(Request $request): ReportPeriod
    {
        if (! $request->filled('bas') && ! $request->filled('bit')) {
            return ReportPeriod::currentMonth();
        }

        $rule = ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'];
        $data = $request->only(['bas', 'bit']);

        if (Validator::make($data, ['bas' => $rule, 'bit' => $rule])->fails()) {
            throw new BusinessRuleViolation('Başlangıç ve bitiş için geçerli birer tarih seçin.', 'bas');
        }

        return ReportPeriod::of((string) $data['bas'], (string) $data['bit']);
    }

    /** @return array{list<int>|null, string} */
    private function branchScope(Request $request, Employee $employee): array
    {
        $branches = $this->branches($employee);

        if ($request->filled('sube')) {
            $wanted = $request->query('sube');
            $branch = is_string($wanted) && ctype_digit($wanted) ? $branches->firstWhere('id', (int) $wanted) : null;
            abort_if($branch === null, 403, 'Bu şubenin raporunu görme yetkiniz yok.');

            return [[$branch->id], $branch->name];
        }

        if (PanelAccess::seesAllBranches($employee)) {
            return [null, $branches->count() > 1 ? 'Tüm şubeler' : (string) $branches->first()?->name];
        }

        return [array_values(array_map('intval', $branches->modelKeys())), $branches->pluck('name')->implode(', ') ?: 'Şube yok'];
    }

    /** @return Collection<int, Branch> */
    private function branches(Employee $employee): Collection
    {
        return PanelAccess::seesAllBranches($employee) ? Branch::query()->orderBy('name')->get() : $employee->branches()->orderBy('name')->get();
    }

    /** @return array<string, string> */
    private function query(Request $request, Report $report, ReportFilters $filters): array
    {
        return array_filter([
            'bas' => $report->usesPeriod() ? $filters->period->from->toDateString() : null,
            'bit' => $report->usesPeriod() ? $filters->period->to->toDateString() : null,
            'sube' => $report->usesBranch() && $request->filled('sube') ? (string) $request->query('sube') : null,
        ]);
    }

    /** Hatalı dönem varsayılan dönemle açılan ekranda gösterilir. */
    private function rejected(Report $report, BusinessRuleViolation $e): RedirectResponse
    {
        return redirect()->route('panel.reports.show', ['report' => $report->key()])->withErrors(['form' => $e->getMessage()]);
    }

    private function actor(Request $request): Employee
    {
        $employee = $request->attributes->get('employee');
        abort_unless($employee instanceof Employee, 403);

        return $employee;
    }
}
