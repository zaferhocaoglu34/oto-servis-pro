<?php

namespace App\Modules\Reporting\Support;

/** Hesaplanmış rapor. Ekran, Excel ve PDF aynı nesneyi gösterir; rakamlar bu yüzden her yerde aynıdır. */
final readonly class ReportResult
{
    /**
     * @param  list<ReportCard>  $cards
     * @param  list<ReportTable>  $tables
     * @param  list<string>  $notes
     */
    public function __construct(public array $cards, public array $tables, public array $notes = []) {}

    public function rowCount(): int
    {
        return array_sum(array_map(fn (ReportTable $t): int => count($t->rows), $this->tables));
    }
}
