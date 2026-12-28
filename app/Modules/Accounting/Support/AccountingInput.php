<?php

namespace App\Modules\Accounting\Support;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\Decimal;
use App\Modules\Inventory\Support\Quantity;
use App\Modules\Panel\Http\Middleware\RequirePermission;
use Illuminate\Support\Carbon;

/** Tutar, açıklama ve işlem tarihi doğrulaması. */
final class AccountingInput
{
    public const TIMEZONE = 'Europe/Istanbul';

    public static function amount(mixed $value, string $field = 'amount'): string
    {
        $amount = Quantity::money($value, $field);

        if (Decimal::isZero($amount)) {
            throw new BusinessRuleViolation('Tutar sıfırdan büyük olmalı.', $field);
        }

        return $amount;
    }

    public static function description(?string $value, string $field = 'description', string $message = 'Açıklama yazın.'): string
    {
        $value = trim((string) $value);

        if ($value === '') {
            throw new BusinessRuleViolation($message, $field);
        }

        return mb_substr($value, 0, 200);
    }

    /**
     * Boş veya bugünün tarihi şu andır. Geçmiş tarih yalnız cari.odeme yetkisiyle yazılır (günün öğle saati);
     * ileri tarih kabul edilmez.
     */
    public static function date(?string $value, Employee $actor, string $field): Carbon
    {
        $today = now(self::TIMEZONE)->toDateString();

        if ($value === null || trim($value) === '' || $value === $today) {
            return now();
        }

        if ($value > $today) {
            throw new BusinessRuleViolation('İleri tarihli işlem yazılamaz.', $field);
        }

        if (! RequirePermission::allows($actor, ['cari.odeme'])) {
            throw new BusinessRuleViolation('Geçmiş tarihli işlem için yetkiniz yok.', $field);
        }

        return self::day($value);
    }

    /** "2026-12-24" gününün İstanbul saatiyle öğlesi, UTC olarak. */
    public static function day(string $date): Carbon
    {
        return Carbon::parse($date.' 12:00', self::TIMEZONE)->utc();
    }
}
