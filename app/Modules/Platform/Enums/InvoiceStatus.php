<?php

namespace App\Modules\Platform\Enums;

/**
 * Platform faturası durumu.
 */
enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';
    case Paid = 'paid';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Taslak',
            self::Issued => 'Kesildi',
            self::Paid => 'Ödendi',
            self::Void => 'İptal',
        };
    }
}
