<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Enums\ActorType;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Destek talebindeki mesaj.
 */
class SupportMessage extends MasterModel
{
    protected $table = 'support_messages';

    protected $fillable = [
        'support_ticket_id',
        'author_type',
        'author_id',
        'body',
        'is_internal',
        'attachments',
    ];

    protected function casts(): array
    {
        return [
            'author_type' => ActorType::class,
            'is_internal' => 'boolean',
            'attachments' => 'array',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }
}
