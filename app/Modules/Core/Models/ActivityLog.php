<?php

namespace App\Modules\Core\Models;

use App\Modules\Tenancy\Models\TenantModel;
use LogicException;

/**
 * İşletme içi denetim günlüğü. Yalnızca eklenir: güncelleme ve silme hem burada
 * hem de veritabanı tetikleyicileriyle reddedilir.
 */
class ActivityLog extends TenantModel
{
    public const UPDATED_AT = null;

    protected $table = 'activity_log';

    protected $fillable = [
        'employee_id',
        'user_id',
        'event',
        'subject_type',
        'subject_id',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
        'request_id',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('İşletme denetim günlüğü kayıtları değiştirilemez.'));
        static::deleting(fn () => throw new LogicException('İşletme denetim günlüğü kayıtları silinemez.'));
    }
}
