<?php

namespace App\Modules\Customer\Support;

/**
 * Telefon numarası E.164 biçiminde saklanır (+905321234567).
 * Türkiye numaraları 0 ile, 0 olmadan ya da +90 ile yazılabilir; yabancı numara + veya 00 ile başlar.
 */
final class PhoneNumber
{
    /** Geçerli değilse null döner. */
    public static function normalize(?string $input): ?string
    {
        $input = trim((string) $input);

        if ($input === '') {
            return null;
        }

        if (preg_match('/[^0-9+\s().\-\/]/', $input)) {
            return null;
        }

        $international = str_starts_with($input, '+') || str_starts_with($input, '00');
        $digits = preg_replace('/\D+/', '', $input) ?? '';

        if (str_starts_with($input, '00')) {
            $digits = substr($digits, 2);
        }

        if ($international) {
            if (str_starts_with($digits, '90')) {
                return self::turkish(substr($digits, 2));
            }

            return strlen($digits) >= 8 && strlen($digits) <= 15 && $digits[0] !== '0' ? '+'.$digits : null;
        }

        if (strlen($digits) === 11 && $digits[0] === '0') {
            return self::turkish(substr($digits, 1));
        }

        return strlen($digits) === 10 ? self::turkish($digits) : null;
    }

    /** Ekranda gösterim: +90 532 123 45 67; yabancı numara olduğu gibi. */
    public static function format(?string $e164): string
    {
        if ($e164 === null || $e164 === '') {
            return '';
        }

        if (preg_match('/^\+90(\d{3})(\d{3})(\d{2})(\d{2})$/', $e164, $m)) {
            return "0{$m[1]} {$m[2]} {$m[3]} {$m[4]}";
        }

        return $e164;
    }

    /** Aramada kullanılan yalnız rakamlar. */
    public static function digits(string $input): string
    {
        return preg_replace('/\D+/', '', $input) ?? '';
    }

    private static function turkish(string $national): ?string
    {
        // Alan kodu 2-5 ile başlar (sabit hat 2xx-4xx, mobil 5xx); 10 hane.
        return preg_match('/^[2-5]\d{9}$/', $national) ? '+90'.$national : null;
    }
}
