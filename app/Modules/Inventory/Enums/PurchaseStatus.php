<?php

namespace App\Modules\Inventory\Enums;

enum PurchaseStatus: string
{
    case Draft = 'draft';
    case Posted = 'posted';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Taslak',
            self::Posted => 'Kesinleşti',
            self::Cancelled => 'İptal',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Draft => 'secondary',
            self::Posted => 'success',
            self::Cancelled => 'dark',
        };
    }
}
