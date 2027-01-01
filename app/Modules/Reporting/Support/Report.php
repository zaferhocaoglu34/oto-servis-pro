<?php

namespace App\Modules\Reporting\Support;

/** Yalnız okuyan rapor. Diğer modüllerin tablolarına yazmaz. */
interface Report
{
    public function key(): string;

    public function title(): string;

    public function description(): string;

    /** @return list<string> Hepsi gerekir */
    public function permissions(): array;

    /** Dönem seçilir mi; false ise rapor bugünkü durumu gösterir. */
    public function usesPeriod(): bool;

    /** Şube seçilir mi; cari hesaplar işletme geneli olduğu için alacak ve borç raporlarında seçilmez. */
    public function usesBranch(): bool;

    public function build(ReportFilters $filters): ReportResult;
}
