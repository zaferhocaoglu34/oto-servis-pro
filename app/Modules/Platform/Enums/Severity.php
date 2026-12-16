<?php

namespace App\Modules\Platform\Enums;

/**
 * Denetim olayının önemi.
 */
enum Severity: string
{
    case Info = 'info';
    case Warning = 'warning';
    case Critical = 'critical';

    public function label(): string
    {
        return match ($this) {
            self::Info => 'Bilgi',
            self::Warning => 'Uyarı',
            self::Critical => 'Kritik',
        };
    }
}
