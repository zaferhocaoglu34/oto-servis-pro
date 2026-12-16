<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Enums\InvoiceStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Platformun işletmeye kestiği fatura.
 */
class Invoice extends MasterModel
{
    protected $table = 'invoices';

    protected $fillable = [
        'tenant_id',
        'subscription_id',
        'number',
        'period_start',
        'period_end',
        'subtotal',
        'tax_rate',
        'tax_total',
        'total',
        'currency',
        'status',
        'issued_at',
        'due_at',
        'paid_at',
        'pdf_path',
        'e_invoice_uuid',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'subtotal' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
            'status' => InvoiceStatus::class,
            'issued_at' => 'datetime',
            'due_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }
}
