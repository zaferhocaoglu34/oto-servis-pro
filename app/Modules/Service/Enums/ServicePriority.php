<?php

namespace App\Modules\Service\Enums;

enum ServicePriority: string
{
    case Normal = 'normal';
    case Urgent = 'urgent';

    public function label(): string
    {
        return match ($this) {
            self::Normal => 'Normal',
            self::Urgent => 'Acil',
        };
    }
}
