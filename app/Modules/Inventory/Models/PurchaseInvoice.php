<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Inventory\Enums\PurchaseStatus;
use App\Modules\Platform\Models\Concerns\HasPublicUuid;
use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Alış faturası. Taslak düzenlenir; kesinleşince stok girer, sonra yalnız iptal edilebilir (ters kayıt).
 *
 * @property PurchaseStatus $status
 */
class PurchaseInvoice extends TenantModel
{
    use HasPublicUuid;

    protected $table = 'purchase_invoices';

    protected $guarded = ['id', 'uuid'];

    protected function casts(): array
    {
        return [
            'status' => PurchaseStatus::class,
            'invoice_date' => 'date',
            'due_date' => 'date',
            'posted_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'vat_total' => 'decimal:2',
            'grand_total' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Employee, $this> */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'posted_by')->withTrashed();
    }

    /** @return HasMany<PurchaseInvoiceItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseInvoiceItem::class)->orderBy('sort_order');
    }
}
