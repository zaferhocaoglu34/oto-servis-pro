<?php

namespace App\Modules\Vehicle\Support;

/**
 * Plaka boşluksuz ve büyük harfle saklanır (34 abc 123 → 34ABC123).
 * Türk plakası: il kodu 01–81, 1 harf + 4-5 rakam, 2 harf + 3-4 rakam veya 3 harf + 2-3 rakam.
 */
final class PlateNumber
{
    public static function normalize(?string $input): string
    {
        $value = str_replace(['i', 'ı', 'İ'], ['I', 'I', 'I'], trim((string) $input));
        $value = mb_strtoupper($value, 'UTF-8');

        return preg_replace('/[^A-Z0-9ÇĞÖŞÜ]+/u', '', $value) ?? '';
    }

    public static function isTurkish(string $normalized): bool
    {
        if (! preg_match('/^(\d{2})([A-Z]{1,3})(\d{2,5})$/', $normalized, $m)) {
            return false;
        }

        $province = (int) $m[1];
        $letters = strlen($m[2]);
        $digits = strlen($m[3]);

        if ($province < 1 || $province > 81) {
            return false;
        }

        return match ($letters) {
            1 => $digits === 4 || $digits === 5,
            2 => $digits === 3 || $digits === 4,
            default => $digits === 2 || $digits === 3,
        };
    }

    /** 34ABC123 → 34 ABC 123 */
    public static function format(string $normalized): string
    {
        if (preg_match('/^(\d{2})([A-Z]{1,3})(\d{2,5})$/', $normalized, $m)) {
            return "{$m[1]} {$m[2]} {$m[3]}";
        }

        return $normalized;
    }

    /** Şasi no: 17 karakter, I, O ve Q kullanılmaz. */
    public static function normalizeVin(?string $input): string
    {
        return preg_replace('/[^A-Z0-9]+/', '', strtoupper(trim((string) $input))) ?? '';
    }

    public static function isValidVin(string $vin): bool
    {
        return (bool) preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $vin);
    }
}
