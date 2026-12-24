<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Accounting\Enums\CurrentAccountType;
use App\Modules\Accounting\Enums\PaymentDirection;
use App\Modules\Accounting\Enums\PaymentMethod;
use App\Modules\Accounting\Enums\PaymentStatus;
use App\Modules\Core\Models\Employee;
use App\Modules\Platform\Models\Concerns\HasPublicUuid;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tahsilat, para iadesi veya tedarikçi ödemesi (T2026-000001). Yanlış kayıt silinmez, iptal edilir: cari ve kasa
 * hareketleri ters kayıtla geri alınır.
 *
 * @property PaymentDirection $direction
 * @property PaymentMethod $method
 * @property PaymentStatus $status
 */
class Payment extends TenantModel
{
    use HasPublicUuid;

    protected $table = 'payments';

    protected $guarded = ['id', 'uuid'];

    protected function casts(): array
    {
        return [
            'direction' => PaymentDirection::class,
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function label(): string
    {
        if ($this->direction === PaymentDirection::In) {
            return 'Tahsilat';
        }

        return $this->account?->account_type === CurrentAccountType::Supplier ? 'Tedarikçi ödemesi' : 'Para iadesi';
    }

    /** @return BelongsTo<CurrentAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(CurrentAccount::class, 'current_account_id');
    }

    /** @return BelongsTo<CashAccount, $this> */
    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class);
    }

    /** @return BelongsTo<ServiceOrder, $this> */
    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    /** @return BelongsTo<Employee, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by')->withTrashed();
    }
}
