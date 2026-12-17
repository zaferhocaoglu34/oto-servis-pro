<?php

namespace App\Modules\Platform\Enums;

/**
 * Denetim günlüğünde işlemi yapan.
 */
enum ActorType: string
{
    case User = 'user';
    case PlatformAdmin = 'platform_admin';
    case System = 'system';

    public function label(): string
    {
        return match ($this) {
            self::User => 'Kullanıcı',
            self::PlatformAdmin => 'Platform yöneticisi',
            self::System => 'Sistem',
        };
    }
}
