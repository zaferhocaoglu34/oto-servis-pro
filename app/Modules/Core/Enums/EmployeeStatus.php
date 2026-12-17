<?php

namespace App\Modules\Core\Enums;

/**
 * Personel durumu.
 */
enum EmployeeStatus: string
{
    case Active = 'active';
    case Passive = 'passive';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Aktif',
            self::Passive => 'Pasif',
        };
    }
}
