<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Accounting\Enums\TransactionType;
use App\Modules\Core\Models\Employee;
use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Cari hesap hareketi. Yalnız AccountLedger yazar; değiştirilmez ve silinmez (veritabanı tetikleyicisi engeller).
 *
 * @property TransactionType $transaction_type
 */
class AccountTransaction extends TenantModel
{
    public const UPDATED_AT = null;

    protected $table = 'account_transactions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'transaction_type' => TransactionType::class,
            'transaction_date' => 'datetime',
            'debit' => 'decimal:2',
            'credit' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<CurrentAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(CurrentAccount::class, 'current_account_id');
    }

    /** @return HasOne<AccountTransaction, $this> Bu hareketi geri alan ters kayıt */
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
