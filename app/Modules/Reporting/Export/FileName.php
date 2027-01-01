<?php

namespace App\Modules\Reporting\Export;

use App\Modules\Reporting\Support\Report;
use App\Modules\Reporting\Support\ReportFilters;

final class FileName
{
    public static function for(Report $report, ReportFilters $filters, string $extension): string
    {
        $from = $filters->period->from->toDateString();

        return 'rapor-'.$report->key().'-'.$from.($filters->period->isSingleDay() ? '' : '_'.$filters->period->to->toDateString()).'.'.$extension;
    }
}
