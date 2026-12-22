<?php

namespace App\Modules\Customer\Enums;

/**
 * Müşteri tipi.
 */
enum CustomerType: string
{
    case Individual = 'individual';
    case Corporate = 'corporate';

    public function label(): string
    {
        return match ($this) {
            self::Individual => 'Bireysel',
            self::Corporate => 'Kurumsal',
        };
    }
}
