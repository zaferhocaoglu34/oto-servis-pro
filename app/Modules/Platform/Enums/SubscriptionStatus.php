<?php

namespace App\Modules\Platform\Enums;

/**
 * Abonelik durumu.
 */
enum SubscriptionStatus: string
{
    case Trialing = 'trialing';
    case Active = 'active';
    case PastDue = 'past_due';
    case Suspended = 'suspended';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Trialing => 'Deneme',
            self::Active => 'Aktif',
            self::PastDue => 'Ödeme başarısız',
            self::Suspended => 'Askıda',
            self::Cancelled => 'İptal',
            self::Expired => 'Süresi doldu',
        };
    }

    /** Bir işletmede aynı anda yalnızca bir "canlı" abonelik bulunabilir. */
    public function isLive(): bool
    {
        return in_array($this, [self::Trialing, self::Active, self::PastDue, self::Suspended], true);
    }
}
