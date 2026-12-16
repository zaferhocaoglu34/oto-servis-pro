<?php

namespace App\Modules\Platform\Enums;

/**
 * Kurulum adımı durumu.
 */
enum StepStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Bekliyor',
            self::Running => 'Çalışıyor',
            self::Succeeded => 'Tamamlandı',
            self::Failed => 'Hatalı',
        };
    }
}
