<?php

namespace App\Modules\Platform\Enums;

/**
 * Platform yöneticisi rolü.
 */
enum PlatformAdminRole: string
{
    case SuperAdmin = 'super_admin';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Süper Admin',
        };
    }
}
