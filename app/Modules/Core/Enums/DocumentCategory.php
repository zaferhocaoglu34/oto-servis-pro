<?php

namespace App\Modules\Core\Enums;

/**
 * Belge kategorisi.
 */
enum DocumentCategory: string
{
    case Photo = 'photo';
    case Inspection = 'inspection';
    case Signature = 'signature';
    case Invoice = 'invoice';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Photo => 'Fotoğraf',
            self::Inspection => 'Kabul formu',
            self::Signature => 'İmza',
            self::Invoice => 'Fatura',
            self::Other => 'Diğer',
        };
    }
}
