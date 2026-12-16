<?php

namespace App\Modules\Platform\Enums;

/**
 * İşletme veritabanı şema durumu.
 */
enum MigrationStatus: string
{
    case UpToDate = 'up_to_date';
    case Pending = 'pending';
    case Running = 'running';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::UpToDate => 'Güncel',
            self::Pending => 'Bekliyor',
            self::Running => 'Çalışıyor',
            self::Failed => 'Hatalı',
        };
    }
}
