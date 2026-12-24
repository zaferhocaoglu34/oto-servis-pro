<?php

namespace App\Modules\Accounting\Support;

use App\Modules\Accounting\Models\CashAccount;
use App\Modules\Accounting\Models\CashMovement;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\Decimal;
use App\Modules\Core\Support\Money;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Kasa defteri: cash_movements tablosuna ve hesap bakiyesine yazan tek yer. Kasa hesapları cari hesaptan sonra,
 * id sırasıyla kilitlenir. Nakit kasa eksiye düşemez; yalnız yanlış tahsilatın iptali buna izin verir.
 */
class CashLedger
{
    /**
     * @param  list<int>  $ids
     * @return array<int, CashAccount>
     */
    public function lock(array $ids): array
    {
        if (DB::connection(TenantContext::CONNECTION)->transactionLevel() === 0) {
            throw new LogicException('Kasa hareketi transaction içinde yazılmalıdır.');
        }

        $ids = array_values(array_unique($ids));
        sort($ids);
        $accounts = [];

        foreach ($ids as $id) {
            $accounts[$id] = CashAccount::query()->lockForUpdate()->findOrFail($id);
        }

        return $accounts;
    }

    /**
     * @param  list<CashEntry>  $entries
     * @return list<CashMovement>
     */
    public function post(array $entries, ?Employee $actor, bool $allowNegative = false, string $errorField = 'amount'): array
    {
        $accounts = $this->lock(array_map(fn (CashEntry $e) => $e->accountId, $entries));
        $balances = array_map(fn (CashAccount $a) => (string) $a->balance, $accounts);
        $written = [];
        $now = now();

        foreach ($entries as $e) {
            $account = $accounts[$e->accountId];
            $before = $balances[$e->accountId];
            $balances[$e->accountId] = Decimal::add($before, $e->amount, 2);

            if (Decimal::isNegative($e->amount) && Decimal::isNegative($balances[$e->accountId]) && ! $allowNegative && ! $account->account_type->mayGoNegative()) {
                throw new BusinessRuleViolation("{$account->name} hesabında yeterli para yok (bakiye ".Money::format($before).').', $errorField);
            }

            $written[] = CashMovement::query()->create([
                'cash_account_id' => $e->accountId,
                'movement_type' => $e->type,
                'movement_date' => $e->date,
                'amount' => $e->amount,
                'balance_after' => $balances[$e->accountId],
                'description' => $e->description === null ? null : mb_substr($e->description, 0, 255),
                'source_type' => $e->sourceType,
                'source_id' => $e->sourceId,
                'reversal_of_id' => $e->reversalOfId,
                'idempotency_key' => $e->idempotencyKey,
                'created_by' => $actor?->id,
                'created_at' => $now,
            ]);
        }

        foreach ($balances as $id => $balance) {
            CashAccount::query()->whereKey($id)->update(['balance' => $balance, 'lock_version' => DB::raw('lock_version + 1'), 'updated_at' => $now]);
        }

        return $written;
    }

    public function reversalEntry(CashMovement $movement, string $description): CashEntry
    {
        return new CashEntry(
            (int) $movement->cash_account_id,
            $movement->movement_type,
            Decimal::neg((string) $movement->amount, 2),
            now(),
            $description,
            $movement->source_type,
            $movement->source_id === null ? null : (int) $movement->source_id,
            $movement->id,
        );
    }
}
