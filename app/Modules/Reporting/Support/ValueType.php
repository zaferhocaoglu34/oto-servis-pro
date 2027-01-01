<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Core\Support\Decimal;
use App\Modules\Core\Support\Money;

/** Rapor değerinin türü. Değerler ham (ondalık dizgi, Y-m-d) taşınır; biçim yalnız gösterimde ve dosyada uygulanır. */
enum ValueType
{
    case Text;
    case Count;
    case Quantity;
    case Money;
    case Cost;
    case Percent;
    case Days;
    case Date;

    public function format(?string $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($this) {
            self::Text => $value,
            self::Count, self::Quantity => Decimal::forDisplay($value),
            self::Money => Money::format($value),
            self::Cost => Decimal::forDisplay($value).' TL',
            self::Percent => (Decimal::isNegative($value) ? '-' : '').'%'.ltrim(Decimal::forDisplay($value), '-'),
            self::Days => Decimal::forDisplay($value).' gün',
            self::Date => implode('.', array_reverse(explode('-', $value))),
        };
    }

    public function isNumeric(): bool
    {
        return ! in_array($this, [self::Text, self::Date], true);
    }

    /** Excel sayı biçimi. */
    public function excelFormat(): ?string
    {
        return match ($this) {
            self::Count => '#,##0',
            self::Quantity => '#,##0.###',
            self::Money => '#,##0.00',
            self::Cost => '#,##0.00##',
            self::Percent, self::Days => '#,##0.0',
            default => null,
        };
    }
}
