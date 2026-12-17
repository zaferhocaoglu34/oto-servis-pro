<?php

namespace App\Modules\Platform\Enums;

/**
 * Paket özelliği tipi.
 */
enum FeatureType: string
{
    case Boolean = 'boolean';
    case Limit = 'limit';

    public function label(): string
    {
        return match ($this) {
            self::Boolean => 'Açık/Kapalı',
            self::Limit => 'Sayısal limit',
        };
    }
}
