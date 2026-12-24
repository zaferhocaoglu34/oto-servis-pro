<?php

namespace App\Modules\Accounting\Support;

use App\Modules\Accounting\Enums\TransactionType;
use App\Modules\Accounting\Models\AccountTransaction;
use App\Modules\Accounting\Models\CurrentAccount;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\Decimal;
use App\Modules\Inventory\Support\Quantity;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** Açılış bakiyesi, elle borç/alacak kaydı, bunların ters kaydı ve risk limiti (cari.odeme). */
class ManualEntries
{
    public function __construct(
        private readonly AccountLedger $ledger,
        private readonly ActivityLogger $activity,
    ) {}

    /** @param  array<string, mixed>  $data  side (debit|credit), kind (opening|manual), amount, date, description, idempotency_key */
    public function record(CurrentAccount $account, array $data, Employee $actor): AccountTransaction
    {
        $amount = AccountingInput::amount($data['amount'] ?? '');
        $description = AccountingInput::description($data['description'] ?? null);
        $date = AccountingInput::date($data['date'] ?? null, $actor, 'date');
        $type = TransactionType::from((string) $data['kind']);
        $signed = $data['side'] === 'debit' ? $amount : Decimal::neg($amount, 2);

        return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($account, $data, $actor, $amount, $description, $date, $type, $signed): AccountTransaction {
            $this->ledger->lock($account->id);
            $existing = AccountTransaction::query()->where('idempotency_key', $data['idempotency_key'])->first();

            if ($existing !== null) {
                return $existing;
            }

            $row = $this->ledger->post([new AccountEntry($account->id, $type, $signed, $date, $description, idempotencyKey: (string) $data['idempotency_key'])], $actor)[0];
            $this->activity->log('accounting.manual_entry', $account, null, ['transaction_id' => $row->id, 'kind' => $type->value, 'side' => $data['side'], 'amount' => $amount, 'description' => $description], $actor);

            return $row;
        });
    }

    public function reverse(CurrentAccount $account, AccountTransaction $transaction, string $reason, Employee $actor): void
    {
        $reason = AccountingInput::description($reason, 'reason', 'Gerekçe yazın.');

        DB::connection(TenantContext::CONNECTION)->transaction(function () use ($account, $transaction, $reason, $actor): void {
            $this->ledger->lock($account->id);

            if (! $transaction->transaction_type->isManual() || $transaction->reversal_of_id !== null) {
                throw new BusinessRuleViolation('Bu hareket buradan geri alınamaz; ilgili servis, fatura veya tahsilat kaydından işlem yapın.');
            }

            if (AccountTransaction::query()->where('reversal_of_id', $transaction->id)->exists()) {
                throw new BusinessRuleViolation('Bu hareketin ters kaydı zaten var.');
            }

            $this->ledger->reverse($transaction, 'Ters kayıt: '.$reason, $actor);
            $this->activity->log('accounting.manual_entry_reversed', $account, null, ['transaction_id' => $transaction->id, 'reason' => $reason], $actor);
        });
    }

    /** Boş limit sınırsız, 0 veresiye yok demektir. */
    public function setRiskLimit(CurrentAccount $account, ?string $limit, Employee $actor): void
    {
        $value = $limit === null || trim($limit) === '' ? null : Quantity::money($limit, 'risk_limit');

        DB::connection(TenantContext::CONNECTION)->transaction(function () use ($account, $value, $actor): void {
            $locked = $this->ledger->lock($account->id);
            $old = $locked->risk_limit;
            $locked->forceFill(['risk_limit' => $value])->save();
            $this->activity->log('accounting.risk_limit_changed', $locked, ['risk_limit' => $old], ['risk_limit' => $value], $actor);
        });
    }
}
