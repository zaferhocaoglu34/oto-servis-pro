<?php

namespace App\Modules\Core\Support;

/**
 * Ondalık hesap (bcmath). Miktar, maliyet ve tutarlar dizgi olarak taşınır; float kullanılmaz.
 * Yuvarlama yarımı sıfırdan uzağa (TL hesabındaki alışılmış yuvarlama).
 */
final class Decimal
{
    private const WORK_SCALE = 10;

    public static function add(string $a, string $b, int $scale = 4): string
    {
        return self::round(bcadd(self::n($a), self::n($b), self::WORK_SCALE), $scale);
    }

    public static function sub(string $a, string $b, int $scale = 4): string
    {
        return self::round(bcsub(self::n($a), self::n($b), self::WORK_SCALE), $scale);
    }

    public static function mul(string $a, string $b, int $scale = 4): string
    {
        return self::round(bcmul(self::n($a), self::n($b), self::WORK_SCALE), $scale);
    }

    public static function div(string $a, string $b, int $scale = 4): string
    {
        if (self::cmp($b, '0') === 0) {
            throw new \DivisionByZeroError('Sıfıra bölme.');
        }

        return self::round(bcdiv(self::n($a), self::n($b), self::WORK_SCALE), $scale);
    }

    public static function cmp(string $a, string $b): int
    {
        return bccomp(self::n($a), self::n($b), self::WORK_SCALE);
    }

    public static function neg(string $a, int $scale = 4): string
    {
        return self::round(bcmul(self::n($a), '-1', self::WORK_SCALE), $scale);
    }

    public static function isNegative(string $a): bool
    {
        return self::cmp($a, '0') < 0;
    }

    public static function isZero(string $a): bool
    {
        return self::cmp($a, '0') === 0;
    }

    public static function round(string $value, int $scale): string
    {
        $value = self::n($value);
        $half = '0.'.str_repeat('0', $scale).'5';
        $adjusted = str_starts_with($value, '-') ? bcsub($value, $half, $scale + 1) : bcadd($value, $half, $scale + 1);
        $result = bcadd($adjusted, '0', $scale);

        return self::isNegativeZero($result) ? ltrim($result, '-') : $result;
    }

    /** "4.500" → "4,5"; tam sayıda ondalık gösterilmez. */
    public static function forDisplay(string $value): string
    {
        $value = self::n($value);
        $trimmed = str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
        [$whole, $fraction] = array_pad(explode('.', $trimmed, 2), 2, '');
        $negative = str_starts_with($whole, '-');
        $whole = ltrim($whole, '-');
        $grouped = strrev(implode('.', str_split(strrev($whole), 3)));

        return ($negative ? '-' : '').$grouped.($fraction !== '' ? ','.$fraction : '');
    }

    /** Form alanı için binlik ayırıcısız gösterim: "1234.500" → "1234,5". */
    public static function forInput(string $value): string
    {
        $value = self::n($value);
        $trimmed = str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;

        return str_replace('.', ',', $trimmed === '' || $trimmed === '-' ? '0' : $trimmed);
    }

    /** Formdaki "1.250,5" ya da "1250.5" değerini "1250.5" yapar; geçersizse null. */
    public static function parse(?string $input): ?string
    {
        $value = str_replace(' ', '', trim((string) $input));

        if ($value === '') {
            return null;
        }

        if (str_contains($value, ',')) {
            $value = str_replace(['.', ','], ['', '.'], $value);
        }

        return preg_match('/^-?\d{1,12}(\.\d{1,4})?$/', $value) === 1 ? $value : null;
    }

    private static function n(string $value): string
    {
        $value = trim($value);

        return $value === '' ? '0' : $value;
    }

    private static function isNegativeZero(string $value): bool
    {
        return str_starts_with($value, '-') && bccomp($value, '0', 20) === 0;
    }
}
