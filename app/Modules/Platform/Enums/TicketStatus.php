<?php

namespace App\Modules\Platform\Enums;

/**
 * Destek talebi durumu.
 */
enum TicketStatus: string
{
    case Open = 'open';
    case WaitingCustomer = 'waiting_customer';
    case WaitingSupport = 'waiting_support';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Açık',
            self::WaitingCustomer => 'İşletme yanıtı bekleniyor',
            self::WaitingSupport => 'Destek yanıtı bekleniyor',
            self::Resolved => 'Çözüldü',
            self::Closed => 'Kapandı',
        };
    }
}
