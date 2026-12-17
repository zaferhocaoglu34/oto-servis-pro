<?php

namespace App\Modules\Platform\Enums;

/**
 * İşletme türü.
 */
enum BusinessType: string
{
    case AutoService = 'auto_service';
    case Tire = 'tire';
    case BodyPaint = 'body_paint';
    case Maintenance = 'maintenance';

    public function label(): string
    {
        return match ($this) {
            self::AutoService => 'Oto servis',
            self::Tire => 'Lastik servisi',
            self::BodyPaint => 'Kaporta-boya',
            self::Maintenance => 'Bakım servisi',
        };
    }
}
