<?php

namespace App\Modules\Accounting\Support;

use App\Modules\Accounting\Enums\CurrentAccountType;
use App\Modules\Accounting\Models\CurrentAccount;
use App\Modules\Core\Support\Decimal;
use App\Modules\Core\Support\DocumentNumbers;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Supplier;

/**
 * Cari hesap açılışı ve kart bilgisi. Bakiyeye dokunmaz; hareketleri ve bakiyeyi yalnız AccountLedger yazar.
 * Çağıranın transaction'ı içinde çalışır.
 */
class CurrentAccountService
{
    public function __construct(private readonly DocumentNumbers $numbers) {}

    public function openForCustomer(Customer $customer): CurrentAccount
    {
        return CurrentAccount::query()->create([
            'code' => $this->numbers->next('current_account'),
            'account_type' => CurrentAccountType::Customer,
            'customer_id' => $customer->id,
            'name' => $customer->display_name,
            'is_active' => true,
        ]);
    }

    public function syncCustomer(Customer $customer): void
    {
        CurrentAccount::query()->where('customer_id', $customer->id)->update([
            'name' => $customer->display_name,
            'is_active' => ! $customer->trashed(),
        ]);
    }

    public function openForSupplier(Supplier $supplier): CurrentAccount
    {
        return CurrentAccount::query()->create([
            'code' => $this->numbers->next('current_account'),
            'account_type' => CurrentAccountType::Supplier,
            'supplier_id' => $supplier->id,
            'name' => $supplier->company_name,
            'is_active' => true,
        ]);
    }

    public function syncSupplier(Supplier $supplier): void
    {
        CurrentAccount::query()->where('supplier_id', $supplier->id)->update([
            'name' => $supplier->company_name,
            'is_active' => ! $supplier->trashed(),
        ]);
    }

    /** KVKK: bakiyesi sıfır olmayan müşterinin kimliği silinemez. Hesabı kilitler. */
    public function hasBalance(Customer $customer): bool
    {
        $account = CurrentAccount::query()->where('customer_id', $customer->id)->lockForUpdate()->first();

        return $account !== null && ! Decimal::isZero((string) $account->balance);
    }

    /** Hareketi veya bakiyesi olan cari kapatılamaz. */
    public function canClose(Customer|Supplier $owner): bool
    {
        $account = CurrentAccount::query()->where($owner instanceof Customer ? 'customer_id' : 'supplier_id', $owner->id)->lockForUpdate()->first();

        if ($account === null) {
            return true;
        }

        // decimal:2 cast'i dizgi döner; kayan noktaya çevrilmeden karşılaştırılır.
        return in_array((string) $account->balance, ['0.00', '-0.00'], true)
            && ! $account->getConnection()->table('account_transactions')->where('current_account_id', $account->id)->exists();
    }
}
