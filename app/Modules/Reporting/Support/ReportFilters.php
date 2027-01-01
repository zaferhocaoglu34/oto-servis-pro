<?php

namespace App\Modules\Reporting\Support;

use Illuminate\Database\Query\Builder;

/**
 * Bir raporun süzgeçleri ve görene göre sınırları. Şube sınırı burada kesinleşir: null bütün şubeler (yalnız sahip ve
 * yönetici), liste yalnız o şubeler demektir.
 */
final readonly class ReportFilters
{
    /** @param  list<int>|null  $branchIds */
    public function __construct(
        public ReportPeriod $period,
        public ?array $branchIds,
        public string $branchLabel,
        public bool $seesCost = false,
        public bool $seesPhones = false,
    ) {}

    public function branches(Builder $query, string $column): Builder
    {
        return $this->branchIds === null ? $query : $query->whereIn($column, $this->branchIds);
    }

    public function withPeriod(ReportPeriod $period): self
    {
        return new self($period, $this->branchIds, $this->branchLabel, $this->seesCost, $this->seesPhones);
    }
}
