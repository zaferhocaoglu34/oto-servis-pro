<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Accounting\Enums\CashMovementType;
use App\Modules\Core\Models\Employee;
use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Kasa/banka/POS hareketi. Yalnız CashLedger yazar; değiştirilmez ve silinmez.
 *
 * @property CashMovementType $movement_type
 */
class CashMovement extends TenantModel
{
    public const UPDATED_AT = null;

    protected $table = 'cash_movements';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'movement_type' => CashMovementType::class,
            'movement_date' => 'datetime',
            'amount' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<CashAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'cash_account_id');
    }

    /** @return HasOne<CashMovement, $this> */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }

    /** @return BelongsTo<Employee, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by')->withTrashed();
    }
}
