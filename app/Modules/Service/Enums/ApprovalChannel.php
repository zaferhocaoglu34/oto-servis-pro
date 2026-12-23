<?php

namespace App\Modules\Service\Enums;

enum ApprovalChannel: string
{
    case Phone = 'phone';
    case InPerson = 'in_person';
    case WhatsApp = 'whatsapp';

    public function label(): string
    {
        return match ($this) {
            self::Phone => 'Telefon',
            self::InPerson => 'Yüz yüze',
            self::WhatsApp => 'WhatsApp',
        };
    }
}
