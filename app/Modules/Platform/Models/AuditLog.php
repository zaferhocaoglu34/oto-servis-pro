<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Enums\ActorType;
use App\Modules\Platform\Enums\Severity;
use LogicException;

/**
 * Platform ve güvenlik olayları. Yalnızca eklenir: güncelleme ve silme hem burada
 * hem de veritabanı tetikleyicileriyle reddedilir. Kayıt AuditLogger üzerinden yazılır.
 */
class AuditLog extends MasterModel
{
    public const UPDATED_AT = null;

    public const CREATED_AT = null;

    public $timestamps = false;

    protected $table = 'audit_logs';

    protected $fillable = [
        'occurred_at',
        'actor_type',
        'actor_id',
        'tenant_id',
        'event',
        'severity',
        'subject_type',
        'subject_id',
        'ip_address',
        'user_agent',
        'properties',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime:Y-m-d H:i:s.v',
            'actor_type' => ActorType::class,
            'severity' => Severity::class,
            'properties' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Denetim günlüğü kayıtları değiştirilemez.'));
        static::deleting(fn () => throw new LogicException('Denetim günlüğü kayıtları silinemez.'));
    }
}
