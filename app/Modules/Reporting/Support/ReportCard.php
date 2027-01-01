<?php

namespace App\Modules\Reporting\Support;

/** Raporun başındaki tek rakam. */
final readonly class ReportCard
{
    public function __construct(
        public string $label,
        public string $value,
        public ValueType $type = ValueType::Money,
        public ?string $hint = null,
    ) {}
}
