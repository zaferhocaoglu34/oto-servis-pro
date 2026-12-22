<?php

namespace App\Modules\Vehicle\Enums;

/**
 * Araç vites tipi.
 */
enum Transmission: string
{
    case Manual = 'manual';
    case Automatic = 'automatic';
    case SemiAutomatic = 'semi_automatic';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Manuel',
            self::Automatic => 'Otomatik',
            self::SemiAutomatic => 'Yarı otomatik',
        };
    }
}
