<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Enums\PaymentStatus;
use App\Modules\Platform\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Platformun işletmeden aldığı abonelik ödemesi.
 */
class Payment extends MasterModel
{
    use HasPublicUuid;

    protected $table = 'payments';

    protected $fillable = [
        'tenant_id',
        'subscription_id',
        'invoice_id',
        'amount',
        'currency',
        'status',
        'provider',
        'provider_payment_ref',
        'idempotency_key',
        'attempt_no',
        'failure_code',
        'failure_message',
        'paid_at',
        'provider_response',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => PaymentStatus::class,
            'paid_at' => 'datetime',
            'provider_response' => 'array',
            'attempt_no' => 'integer',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}
