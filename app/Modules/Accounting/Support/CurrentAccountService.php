<?php

namespace App\Modules\Accounting\Support;

use App\Modules\Accounting\Enums\CurrentAccountType;
use App\Modules\Accounting\Models\CurrentAccount;
use App\Modules\Core\Support\DocumentNumbers;
use App\Modules\Customer\Models\Customer;

/**
 * Cari hesap açılışı ve kart bilgisi. Bakiye ve hareketler Aşama 8'de (cari defter) gelir;
 * bu sınıf bakiyeye dokunmaz. Çağıranın transaction'ı içinde çalışır.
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

    /** Hareketi veya bakiyesi olan cari kapatılamaz. */
    public function canClose(Customer $customer): bool
    {
        $account = CurrentAccount::query()->where('customer_id', $customer->id)->first();

        if ($account === null) {
            return true;
        }

        // decimal:2 cast'i dizgi döner; kayan noktaya çevrilmeden karşılaştırılır.
        return in_array((string) $account->balance, ['0.00', '-0.00'], true)
            && ! $account->getConnection()->table('account_transactions')->where('current_account_id', $account->id)->exists();
    }
}
