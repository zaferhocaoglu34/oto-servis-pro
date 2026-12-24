<?php

namespace App\Modules\Accounting\Enums;

enum PaymentStatus: string
{
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return $this === self::Completed ? 'Geçerli' : 'İptal';
    }
}
