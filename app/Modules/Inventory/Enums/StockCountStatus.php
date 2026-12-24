<?php

namespace App\Modules\Inventory\Enums;

enum StockCountStatus: string
{
    case Open = 'open';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Sayım sürüyor',
            self::Completed => 'Tamamlandı',
            self::Cancelled => 'İptal',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::Completed => 'success',
            self::Cancelled => 'dark',
        };
    }
}
