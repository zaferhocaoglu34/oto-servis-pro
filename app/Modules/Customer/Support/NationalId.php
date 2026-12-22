<?php

namespace App\Modules\Customer\Support;

/**
 * TC kimlik no ve vergi no doğrulaması, arama özeti ve maskeleme.
 * TCKN veritabanında şifreli durur; aramada geri döndürülemez HMAC özeti kullanılır.
 */
final class NationalId
{
    public static function isValidTckn(string $value): bool
    {
        if (! preg_match('/^[1-9]\d{10}$/', $value)) {
            return false;
        }

        $d = array_map('intval', str_split($value));
        $odd = $d[0] + $d[2] + $d[4] + $d[6] + $d[8];
        $even = $d[1] + $d[3] + $d[5] + $d[7];

        if ((($odd * 7) - $even) % 10 !== $d[9]) {
            return false;
        }

        return array_sum(array_slice($d, 0, 10)) % 10 === $d[10];
    }

    public static function isValidVkn(string $value): bool
    {
        return (bool) preg_match('/^\d{10}$/', $value);
    }

    /** Arama ve eşleştirme için özet; uygulama anahtarından türetilen ayrı bir anahtarla. */
    public static function hash(string $tckn): string
    {
        $key = hash_hmac('sha256', 'customer.national_id', (string) config('app.key'));

        return hash_hmac('sha256', $tckn, $key);
    }

    /** *******4512 */
    public static function mask(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return str_repeat('*', max(strlen($value) - 4, 0)).substr($value, -4);
    }
}
