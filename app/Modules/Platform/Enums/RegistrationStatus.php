<?php

namespace App\Modules\Platform\Enums;

/**
 * Self-service kayıt durumu.
 */
enum RegistrationStatus: string
{
    case PendingVerification = 'pending_verification';
    case Verified = 'verified';
    case Provisioning = 'provisioning';
    case Completed = 'completed';
    case Rejected = 'rejected';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::PendingVerification => 'Doğrulama bekliyor',
            self::Verified => 'Doğrulandı',
            self::Provisioning => 'Kuruluyor',
            self::Completed => 'Tamamlandı',
            self::Rejected => 'Reddedildi',
            self::Expired => 'Süresi doldu',
        };
    }
}
