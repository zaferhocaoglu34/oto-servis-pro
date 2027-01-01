<?php

namespace Tests\Support;

use App\Modules\Reporting\Support\ReportCatalog;
use App\Modules\Reporting\Support\ReportFilters;
use App\Modules\Reporting\Support\ReportPeriod;
use App\Modules\Reporting\Support\ReportResult;
use Illuminate\Support\Carbon;

/** Rapor testlerinin ortak adımları (Aşama 10). InteractsWithAccounting ile birlikte kullanılır. */
trait InteractsWithReports
{
    /** @param  list<int>|null  $branchIds */
    private function report(string $key, string $from, ?string $to = null, bool $cost = true, ?array $branchIds = null): ReportResult
    {
        return $this->db(function () use ($key, $from, $to, $cost, $branchIds): ReportResult {
            $report = app(ReportCatalog::class)->find($key);
            $this->assertNotNull($report);

            return $report->build(new ReportFilters(ReportPeriod::of($from, $to ?? $from), $branchIds, 'Merkez', $cost, true));
        });
    }

    private function card(ReportResult $result, string $label): string
    {
        foreach ($result->cards as $card) {
            if ($card->label === $label) {
                return $card->value;
            }
        }

        $this->fail("Kart yok: {$label}");
    }

    /**
     * Tablonun satırları, ilk sütuna göre.
     *
     * @return array<string, array<string, string|null>>
     */
    private function rows(ReportResult $result, string $title): array
    {
        foreach ($result->tables as $table) {
            if ($table->title === $title) {
                return array_column($table->rows, null, $table->columns[0]->key);
            }
        }

        $this->fail("Tablo yok: {$title}");
    }

    /** @return array<string, string|null> */
    private function total(ReportResult $result, string $title): array
    {
        foreach ($result->tables as $table) {
            if ($table->title === $title) {
                return $table->total ?? [];
            }
        }

        $this->fail("Tablo yok: {$title}");
    }

    /** Zamanı ileri alır ve oturumu yeniler. */
    private function at(string $istanbul): void
    {
        $this->travelTo(Carbon::parse($istanbul, 'Europe/Istanbul')->utc());
        $this->post($this->panelUrl($this->tenant, 'cikis'));
        $this->loginOwner();
    }
}
