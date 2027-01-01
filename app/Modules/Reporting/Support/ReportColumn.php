<?php

namespace App\Modules\Reporting\Support;

final readonly class ReportColumn
{
    public function __construct(
        public string $key,
        public string $label,
        public ValueType $type = ValueType::Text,
    ) {}
}
