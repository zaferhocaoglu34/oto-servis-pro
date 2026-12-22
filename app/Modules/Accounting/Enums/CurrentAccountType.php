<?php

namespace App\Modules\Accounting\Enums;

/**
 * Cari hesap tipi.
 */
enum CurrentAccountType: string
{
    case Customer = 'customer';
    case Supplier = 'supplier';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Customer => 'Müşteri',
            self::Supplier => 'Tedarikçi',
            self::Other => 'Diğer',
        };
    }
}
