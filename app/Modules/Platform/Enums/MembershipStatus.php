<?php

namespace App\Modules\Platform\Enums;

/**
 * İşletme üyeliği durumu.
 */
enum MembershipStatus: string
{
    case Invited = 'invited';
    case Active = 'active';
    case Disabled = 'disabled';

    public function label(): string
    {
        return match ($this) {
            self::Invited => 'Davet edildi',
            self::Active => 'Aktif',
            self::Disabled => 'Pasif',
        };
    }
}
