<?php

namespace App\Modules\Platform\Enums;

/**
 * Kullanıcı hesap durumu.
 */
enum UserStatus: string
{
    case Active = 'active';
    case Disabled = 'disabled';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Aktif',
            self::Disabled => 'Pasif',
        };
    }
}
