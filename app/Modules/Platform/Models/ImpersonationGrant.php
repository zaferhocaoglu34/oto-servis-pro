<?php

namespace App\Modules\Platform\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Süper adminin destek için işletme adına giriş izni (işletme onaylı, süreli).
 */
class ImpersonationGrant extends MasterModel
{
    protected $table = 'impersonation_grants';

    protected $fillable = [
        'tenant_id',
        'platform_admin_id',
        'support_ticket_id',
        'reason',
        'approved_by_user_id',
        'approved_at',
        'expires_at',
        'started_at',
        'ended_at',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'approved_at' => 'datetime',
            'expires_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'platform_admin_id');
    }

    /** Onaylı, süresi dolmamış ve geri çekilmemiş izin kullanılabilir. */
    public function isUsable(): bool
    {
        return $this->approved_at !== null
            && $this->revoked_at === null
            && $this->expires_at->isFuture();
    }
}
