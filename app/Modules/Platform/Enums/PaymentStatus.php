<?php

namespace App\Modules\Platform\Enums;

/**
 * Platform ödemesi durumu.
 */
enum PaymentStatus: string
{
    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Bekliyor',
            self::Succeeded => 'Başarılı',
            self::Failed => 'Başarısız',
            self::Refunded => 'İade',
        };
    }
}
