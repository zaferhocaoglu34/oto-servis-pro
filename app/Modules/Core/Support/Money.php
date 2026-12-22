<?php

namespace App\Modules\Core\Support;

/**
 * Para gösterimi. DECIMAL değerler dizgi olarak gelir; kayan noktaya çevrilmeden biçimlenir.
 */
final class Money
{
    /** "-12345.60" → "-12.345,60 TL" */
    public static function format(string|int|null $amount, bool $withCurrency = true): string
    {
        $value = trim((string) ($amount ?? '0'));
        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '+-');
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $whole = ltrim($whole, '0') ?: '0';
        $fraction = substr(str_pad($fraction, 2, '0'), 0, 2);
        $grouped = strrev(implode('.', str_split(strrev($whole), 3)));
        $negative = $negative && ($whole !== '0' || $fraction !== '00');

        return ($negative ? '-' : '').$grouped.','.$fraction.($withCurrency ? ' TL' : '');
    }
}
