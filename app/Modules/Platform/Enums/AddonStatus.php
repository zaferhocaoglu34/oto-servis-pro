<?php

namespace App\Modules\Platform\Enums;

/**
 * Ek modül durumu.
 */
enum AddonStatus: string
{
    case Active = 'active';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Aktif',
            self::Cancelled => 'İptal',
        };
    }
}
