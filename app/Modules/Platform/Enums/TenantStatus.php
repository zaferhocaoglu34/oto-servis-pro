<?php

namespace App\Modules\Platform\Enums;

/**
 * İşletme yaşam döngüsü durumu.
 */
enum TenantStatus: string
{
    case Pending = 'pending';
    case Provisioning = 'provisioning';
    case ProvisionFailed = 'provision_failed';
    case Active = 'active';
    case Suspended = 'suspended';
    case Cancelled = 'cancelled';
    case Purged = 'purged';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Kurulum bekliyor',
            self::Provisioning => 'Kuruluyor',
            self::ProvisionFailed => 'Kurulum hatalı',
            self::Active => 'Aktif',
            self::Suspended => 'Askıda',
            self::Cancelled => 'İptal',
            self::Purged => 'Verisi silindi',
        };
    }
}
