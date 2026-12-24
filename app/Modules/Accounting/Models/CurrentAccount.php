<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Accounting\Enums\CurrentAccountType;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cari hesap. Bakiye, hareket defterinden (account_transactions) türetilen önbellektir; elle değiştirilmez.
 *
 * @property CurrentAccountType $account_type
 */
class CurrentAccount extends TenantModel
{
    protected $table = 'current_accounts';

    protected $fillable = ['code', 'account_type', 'customer_id', 'supplier_id', 'name', 'risk_limit', 'is_active'];

    protected function casts(): array
    {
        return [
            'account_type' => CurrentAccountType::class,
            'balance' => 'decimal:2',
            'risk_limit' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    /** @return HasMany<AccountTransaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(AccountTransaction::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
