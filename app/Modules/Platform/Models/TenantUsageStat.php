<?php

namespace App\Modules\Platform\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Gece toplanan işletme kullanım özeti.
 */
class TenantUsageStat extends MasterModel
{
    protected $table = 'tenant_usage_stats';

    protected $fillable = [
        'tenant_id',
        'stat_date',
        'active_users',
        'branches',
        'service_orders_opened',
        'whatsapp_messages_sent',
        'database_size_mb',
        'storage_size_mb',
    ];

    protected function casts(): array
    {
        return [
            'stat_date' => 'date',
            'database_size_mb' => 'decimal:2',
            'storage_size_mb' => 'decimal:2',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
