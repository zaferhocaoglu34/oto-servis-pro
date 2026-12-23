<?php

namespace App\Modules\Service\Enums;

enum ApprovalStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Yanıt bekleniyor',
            self::Approved => 'Onaylandı',
            self::Rejected => 'Reddedildi',
        };
    }

    /** Bootstrap rozet rengi. */
    public function badge(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'success',
            self::Rejected => 'danger',
        };
    }
}
