<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Enums\MembershipStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kullanıcının bir işletmeye erişim yetkisi.
 */
class UserTenantMembership extends MasterModel
{
    protected $table = 'user_tenant_memberships';

    protected $fillable = [
        'user_id',
        'tenant_id',
        'is_owner',
        'status',
        'invited_by_user_id',
        'invitation_token_hash',
        'invitation_expires_at',
        'accepted_at',
        'last_accessed_at',
    ];

    protected $hidden = [
        'invitation_token_hash',
    ];

    protected function casts(): array
    {
        return [
            'is_owner' => 'boolean',
            'status' => MembershipStatus::class,
            'invitation_expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'last_accessed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
