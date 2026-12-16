<?php

namespace App\Modules\Platform\Enums;

/**
 * Destek talebi kategorisi.
 */
enum TicketCategory: string
{
    case Technical = 'technical';
    case Billing = 'billing';
    case Whatsapp = 'whatsapp';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Technical => 'Teknik',
            self::Billing => 'Fatura/ödeme',
            self::Whatsapp => 'WhatsApp',
            self::Other => 'Diğer',
        };
    }
}
