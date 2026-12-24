<?php

namespace App\Modules\Accounting\Enums;

enum CashAccountType: string
{
    case Cash = 'cash';
    case Bank = 'bank';
    case Pos = 'pos';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Kasa',
            self::Bank => 'Banka',
            self::Pos => 'POS',
        };
    }

    public function defaultMethod(): PaymentMethod
    {
        return match ($this) {
            self::Cash => PaymentMethod::Cash,
            self::Bank => PaymentMethod::Transfer,
            self::Pos => PaymentMethod::Card,
        };
    }

    /** Nakit kasa eksiye düşemez; banka ve POS düşebilir. */
    public function mayGoNegative(): bool
    {
        return $this !== self::Cash;
    }
}
