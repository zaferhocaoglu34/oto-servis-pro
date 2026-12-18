<?php

namespace App\Modules\Core\Enums;

/**
 * Özel alan tipi.
 */
enum CustomFieldType: string
{
    case Text = 'text';
    case Number = 'number';
    case Date = 'date';
    case Select = 'select';
    case Boolean = 'boolean';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Metin',
            self::Number => 'Sayı',
            self::Date => 'Tarih',
            self::Select => 'Seçim listesi',
            self::Boolean => 'Evet/Hayır',
        };
    }
}
