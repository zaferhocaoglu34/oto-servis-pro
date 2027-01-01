<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Core\Models\Employee;
use App\Modules\Panel\Http\Middleware\RequirePermission;
use App\Modules\Reporting\Reports\CashReport;
use App\Modules\Reporting\Reports\PayableReport;
use App\Modules\Reporting\Reports\ReceivableReport;
use App\Modules\Reporting\Reports\RevenueReport;
use App\Modules\Reporting\Reports\ServiceReport;
use App\Modules\Reporting\Reports\StockReport;
use App\Modules\Reporting\Reports\TechnicianReport;

class ReportCatalog
{
    private const REPORTS = [
        ServiceReport::class,
        RevenueReport::class,
        TechnicianReport::class,
        CashReport::class,
        ReceivableReport::class,
        PayableReport::class,
        StockReport::class,
    ];

    /** @return list<Report> */
    public function all(): array
    {
        return array_map(fn (string $class): Report => app($class), self::REPORTS);
    }

    public function find(string $key): ?Report
    {
        foreach ($this->all() as $report) {
            if ($report->key() === $key) {
                return $report;
            }
        }

        return null;
    }

    /** @return list<Report> Personelin açabildiği raporlar */
    public function for(Employee $employee): array
    {
        return array_values(array_filter($this->all(), fn (Report $r): bool => self::allows($employee, $r)));
    }

    public static function allows(Employee $employee, Report $report): bool
    {
        foreach ($report->permissions() as $permission) {
            if (! RequirePermission::allows($employee, [$permission])) {
                return false;
            }
        }

        return true;
    }
}
