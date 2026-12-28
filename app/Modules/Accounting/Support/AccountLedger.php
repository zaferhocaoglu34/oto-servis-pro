<?php

namespace App\Modules\Accounting\Support;

use App\Modules\Accounting\Models\AccountTransaction;
use App\Modules\Accounting\Models\CurrentAccount;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\Decimal;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Cari defter: account_transactions tablosuna ve cari bakiyesine yazan tek yer.
 *
 * - Bakiye = Σ borç − Σ alacak. Artı bakiye hesap sahibinin işletmeye borcudur; tedarikçiye borç eksi görünür.
 * - Çağıran transaction açmış olmalıdır. Kilit sırası: servis → ürün → depo bakiyesi → cari hesap → kasa;
 *   birden çok hesap id sırasıyla kilitlenir.
 * - Yanlış hareket silinmez; reverse() ters kayıt yazar.
 */
class AccountLedger
{
    /** Hesabı kilitler ve güncel bakiyesiyle döner. */
    public function lock(int $accountId): CurrentAccount
    {
        $this->assertTransaction();

        return CurrentAccount::query()->lockForUpdate()->findOrFail($accountId);
    }

    /**
     * @param  list<AccountEntry>  $entries
     * @return list<AccountTransaction>
     */
    public function post(array $entries, ?Employee $actor): array
    {
        $this->assertTransaction();
        $ids = array_values(array_unique(array_map(fn (AccountEntry $e) => $e->accountId, $entries)));
        sort($ids);
        $balances = [];

        foreach ($ids as $id) {
            $balances[$id] = (string) $this->lock($id)->balance;
        }

        $written = [];
        $now = now();

        foreach ($entries as $e) {
            if (Decimal::isZero($e->amount)) {
                throw new LogicException('Cari hareket tutarı sıfır olamaz.');
            }

            $credit = Decimal::isNegative($e->amount);
            $balances[$e->accountId] = Decimal::add($balances[$e->accountId], $e->amount, 2);
            $written[] = AccountTransaction::query()->create([
                'current_account_id' => $e->accountId,
                'transaction_date' => $e->date,
                'transaction_type' => $e->type,
                'debit' => $credit ? '0' : $e->amount,
                'credit' => $credit ? Decimal::neg($e->amount, 2) : '0',
                'balance_after' => $balances[$e->accountId],
                'description' => mb_substr($e->description, 0, 255),
                'source_type' => $e->sourceType,
                'source_id' => $e->sourceId,
                'reversal_of_id' => $e->reversalOfId,
                'idempotency_key' => $e->idempotencyKey,
                'created_by' => $actor?->id,
                'created_at' => $now,
            ]);
        }

        foreach ($balances as $id => $balance) {
            CurrentAccount::query()->whereKey($id)->update(['balance' => $balance, 'lock_version' => DB::raw('lock_version + 1'), 'updated_at' => $now]);
        }

        return $written;
    }

    public function reverse(AccountTransaction $transaction, string $description, ?Employee $actor): AccountTransaction
    {
        return $this->post([$this->reversalEntry($transaction, $description)], $actor)[0];
    }

    /** Hareketi geri alacak ters kaydı hazırlar; aynı transaction'da başka hareketlerle birlikte yazılabilir. */
    public function reversalEntry(AccountTransaction $transaction, string $description): AccountEntry
    {
        return new AccountEntry(
            (int) $transaction->current_account_id,
            $transaction->transaction_type,
            Decimal::sub((string) $transaction->credit, (string) $transaction->debit, 2),
            now(),
            $description,
            $transaction->source_type,
            $transaction->source_id === null ? null : (int) $transaction->source_id,
            $transaction->id,
        );
    }

    /** Bir belgenin geri alınmamış cari hareketi (en çok bir tane olur). */
    public function active(string $sourceType, int $sourceId): ?AccountTransaction
    {
        return AccountTransaction::query()
            ->where('source_type', $sourceType)->where('source_id', $sourceId)
            ->whereNull('reversal_of_id')->whereDoesntHave('reversal')
            ->latest('id')->first();
    }

    private function assertTransaction(): void
    {
        if (DB::connection(TenantContext::CONNECTION)->transactionLevel() === 0) {
            throw new LogicException('Cari hareket transaction içinde yazılmalıdır.');
        }
    }
}
