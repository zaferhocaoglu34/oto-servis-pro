<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Enums\TicketCategory;
use App\Modules\Platform\Enums\TicketPriority;
use App\Modules\Platform\Enums\TicketStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * İşletmenin platforma açtığı destek talebi.
 */
class SupportTicket extends MasterModel
{
    protected $table = 'support_tickets';

    protected $fillable = [
        'number',
        'tenant_id',
        'opened_by_user_id',
        'assigned_admin_id',
        'subject',
        'category',
        'priority',
        'status',
        'last_activity_at',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'category' => TicketCategory::class,
            'priority' => TicketPriority::class,
            'status' => TicketStatus::class,
            'last_activity_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class);
    }
}
