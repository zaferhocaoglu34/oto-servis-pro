<?php

namespace App\Modules\Reporting\Export;

use App\Modules\Reporting\Support\Report;
use App\Modules\Reporting\Support\ReportFilters;
use App\Modules\Reporting\Support\ReportPeriod;
use App\Modules\Reporting\Support\ReportResult;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/** Raporun yazdırılabilir hâli. İstendiği anda üretilir, sunucuda saklanmaz. */
class PdfExport
{
    /** PDF üretimi satır sayısıyla ağırlaşır; fazlası Excel ile alınır. */
    public const MAX_ROWS = 1000;

    public function download(Report $report, ReportResult $result, ReportFilters $filters, string $business): Response
    {
        return Pdf::loadHTML($this->html($report, $result, $filters, $business))->setPaper('a4', 'landscape')->download(FileName::for($report, $filters, 'pdf'));
    }

    public function html(Report $report, ReportResult $result, ReportFilters $filters, string $business): string
    {
        return view('pdf.report', [
            'report' => $report, 'result' => $result, 'filters' => $filters, 'business' => $business,
            'printedAt' => now(ReportPeriod::TIMEZONE)->format('d.m.Y H:i'),
        ])->render();
    }
}
