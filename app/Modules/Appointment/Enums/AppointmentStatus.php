<?php

namespace App\Modules\Appointment\Enums;

enum AppointmentStatus: string
{
    case Scheduled = 'scheduled';
    case Converted = 'converted';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Planlandı',
            self::Converted => 'Servise dönüştü',
            self::Cancelled => 'İptal',
            self::NoShow => 'Gelmedi',
        };
    }
}
