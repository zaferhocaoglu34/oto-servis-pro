<?php

namespace App\Modules\Service\Enums;

/** Servis satırı tipi. Parça bu aşamada serbest metindir; ürün kartı bağlantısı Aşama 7'de. */
enum LineType: string
{
    case Labor = 'labor';
    case Part = 'part';
    case External = 'external';

    public function label(): string
    {
        return match ($this) {
            self::Labor => 'İşçilik',
            self::Part => 'Parça',
            self::External => 'Dış hizmet',
        };
    }
}
