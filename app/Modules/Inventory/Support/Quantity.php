<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Support\Decimal;
use App\Modules\Inventory\Models\Unit;

/** Miktar doğrulaması: artı, en çok 3 ondalık; ondalıksız birimde tam sayı. */
final class Quantity
{
    public static function positive(mixed $value, ?Unit $unit, string $field = 'quantity'): string
    {
        $parsed = is_string($value) || is_int($value) ? Decimal::parse((string) $value) : null;

        if ($parsed === null || ! preg_match('/^\d+(\.\d{1,3})?$/', $parsed) || Decimal::cmp($parsed, '0') <= 0 || Decimal::cmp($parsed, '999999999') > 0) {
            throw new BusinessRuleViolation('Miktar sıfırdan büyük olmalı (en çok 3 ondalık).', $field);
        }

        if ($unit !== null && ! $unit->allows_decimal && ! preg_match('/^\d+(\.0{1,3})?$/', $parsed)) {
            throw new BusinessRuleViolation("{$unit->name} biriminde miktar tam sayı olmalı.", $field);
        }

        return Decimal::round($parsed, 3);
    }

    /** Sıfır dahil artı miktar (sayım). */
    public static function nonNegative(mixed $value, ?Unit $unit, string $field): string
    {
        $parsed = is_string($value) || is_int($value) ? Decimal::parse((string) $value) : null;

        if ($parsed !== null && Decimal::isZero($parsed)) {
            return '0.000';
        }

        return self::positive($value, $unit, $field);
    }

    /** Para/maliyet: sıfır veya artı, en çok 4 ondalık. */
    public static function money(mixed $value, string $field, int $scale = 2): string
    {
        $parsed = is_string($value) || is_int($value) ? Decimal::parse((string) $value) : null;

        if ($parsed === null || Decimal::isNegative($parsed) || ! preg_match('/^\d+(\.\d{1,'.$scale.'})?$/', $parsed)) {
            throw new BusinessRuleViolation("Geçerli bir tutar yazın (en çok {$scale} ondalık).", $field);
        }

        return Decimal::round($parsed, $scale);
    }
}
