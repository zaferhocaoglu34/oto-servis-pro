<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Accounting\Enums\CashAccountType;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Panel\Support\PanelAccess;
use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kasa, banka veya POS hesabı. Bakiye cash_movements defterinden türetilen önbellektir; yalnız CashLedger yazar.
 *
 * @property CashAccountType $account_type
 */
class CashAccount extends TenantModel
{
    protected $table = 'cash_accounts';

    protected $fillable = ['branch_id', 'account_type', 'name', 'bank_name', 'iban', 'is_active'];

    protected function casts(): array
    {
        return [
            'account_type' => CashAccountType::class,
            'balance' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Şubeye bağlı personel yalnız kendi şubelerinin hesaplarını görür ve kullanır; sahip ve yönetici hepsini.
     *
     * @param  Builder<CashAccount>  $query
     */
    public function scopeVisibleTo(Builder $query, Employee $employee): void
    {
        if (! PanelAccess::seesAllBranches($employee)) {
            $query->whereIn('branch_id', $employee->branches()->pluck('branches.id'));
        }
    }

    /**
     * Seçim listelerinde nakit kasa önce gelir, sonra POS ve banka.
     *
     * @param  Builder<CashAccount>  $query
     */
    public function scopeInMenuOrder(Builder $query): void
    {
        $query->orderByRaw("FIELD(account_type, 'cash', 'pos', 'bank')")->orderBy('name')->orderBy('id');
    }

    public function isVisibleTo(Employee $employee): bool
    {
        return self::query()->whereKey($this->id)->visibleTo($employee)->exists();
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<CashMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }
}
