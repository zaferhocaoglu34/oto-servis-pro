<?php

namespace App\Modules\Core\Enums;

/**
 * İşletme ayarı değer tipi.
 */
enum SettingType: string
{
    case Boolean = 'boolean';
    case Integer = 'integer';
    case Decimal = 'decimal';
    case String = 'string';
    case Json = 'json';

    public function label(): string
    {
        return match ($this) {
            self::Boolean => 'Evet/Hayır',
            self::Integer => 'Tam sayı',
            self::Decimal => 'Ondalık sayı',
            self::String => 'Metin',
            self::Json => 'Yapılandırılmış veri',
        };
    }
}
