<?php

namespace App\Modules\Platform\Enums;

/**
 * Faturalama dönemi.
 */
enum BillingCycle: string
{
    case Monthly = 'monthly';
    case Yearly = 'yearly';

    public function label(): string
    {
        return match ($this) {
            self::Monthly => 'Aylık',
            self::Yearly => 'Yıllık',
        };
    }
}
