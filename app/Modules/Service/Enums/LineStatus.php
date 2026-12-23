<?php

namespace App\Modules\Service\Enums;

/** Taslak satır silinebilir; onaylı satır silinmez, iptal edilir. */
enum LineStatus: string
{
    case Draft = 'draft';
    case Approved = 'approved';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Onay bekliyor',
            self::Approved => 'Onaylı',
            self::Cancelled => 'İptal',
        };
    }

    /** Bootstrap rozet rengi. */
    public function badge(): string
    {
        return match ($this) {
            self::Draft => 'warning',
            self::Approved => 'success',
            self::Cancelled => 'secondary',
        };
    }
}
