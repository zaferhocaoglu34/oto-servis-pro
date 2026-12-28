<?php

namespace App\Modules\Accounting\Support;

use App\Modules\Accounting\Enums\CashMovementType;
use App\Modules\Accounting\Models\CashAccount;
use App\Modules\Accounting\Models\CashMovement;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\Decimal;
use App\Modules\Inventory\Support\Quantity;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** Kasa, banka ve POS hesapları; transfer, gider ve diğer giriş/çıkış (cari.odeme). */
class CashAccountService
{
    /** Transferin giriş ayağı, çıkış ayağının hareket numarasına bağlanır. */
    public const TRANSFER_SOURCE = 'cash_transfer';

    public function __construct(
        private readonly CashLedger $ledger,
        private readonly ActivityLogger $activity,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function create(array $data, Employee $actor): CashAccount
    {
        $account = CashAccount::query()->create([
            'branch_id' => (int) $data['branch_id'],
            'account_type' => $data['account_type'],
            'name' => trim((string) $data['name']),
            'bank_name' => ($data['bank_name'] ?? null) ?: null,
            'iban' => self::iban($data['iban'] ?? null),
            'is_active' => true,
        ]);
        $this->activity->log('accounting.cash_account_created', $account, null, ['name' => $account->name, 'type' => $account->account_type->value], $actor);

        return $account;
    }

    /** @param  array<string, mixed>  $data */
    public function update(CashAccount $account, array $data, Employee $actor): void
    {
        $account->fill([
            'name' => trim((string) $data['name']),
            'bank_name' => ($data['bank_name'] ?? null) ?: null,
            'iban' => self::iban($data['iban'] ?? null),
            'is_active' => (bool) ($data['is_active'] ?? false),
        ]);
        $changed = array_keys($account->getDirty());
        $account->save();

        if ($changed !== []) {
            $this->activity->log('accounting.cash_account_updated', $account, null, ['fields' => $changed], $actor);
        }
    }

    /** @param  array<string, mixed>  $data  type, amount, date, description, idempotency_key */
    public function record(CashAccount $account, array $data, Employee $actor): CashMovement
    {
        $type = CashMovementType::from((string) $data['type']);

        if (! in_array($type, CashMovementType::manual(), true)) {
            throw new BusinessRuleViolation('Bu hareket türü elle girilemez.', 'type');
        }

        $amount = AccountingInput::amount($data['amount'] ?? '');
        $description = AccountingInput::description($data['description'] ?? null);
        $date = AccountingInput::date($data['date'] ?? null, $actor, 'date');

        return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($account, $data, $actor, $type, $amount, $description, $date): CashMovement {
            $this->assertActive($this->ledger->lock([$account->id]));

            if (($existing = $this->existing((string) $data['idempotency_key'])) !== null) {
                return $existing;
            }

            $signed = $type->isOutflow() ? Decimal::neg($amount, 2) : $amount;
            $movement = $this->ledger->post([new CashEntry($account->id, $type, $signed, $date, $description, idempotencyKey: (string) $data['idempotency_key'])], $actor)[0];
            $this->activity->log('accounting.cash_entry', $account, null, ['movement_id' => $movement->id, 'type' => $type->value, 'amount' => $amount, 'description' => $description], $actor);

            return $movement;
        });
    }

    /**
     * Hesaplar arası transfer; istenirse banka/POS komisyonu aynı işlemde çıkış hesabından gider yazılır.
     *
     * @param  array<string, mixed>  $data  amount, commission, date, description, idempotency_key
     */
    public function transfer(CashAccount $from, CashAccount $to, array $data, Employee $actor): CashMovement
    {
        if ($from->id === $to->id) {
            throw new BusinessRuleViolation('Çıkış ve giriş hesabı aynı olamaz.', 'to_id');
        }

        $amount = AccountingInput::amount($data['amount'] ?? '');
        $commission = trim((string) ($data['commission'] ?? '')) === '' ? '0.00' : Quantity::money($data['commission'], 'commission');
        $date = AccountingInput::date($data['date'] ?? null, $actor, 'date');
        $note = trim((string) ($data['description'] ?? ''));

        return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($from, $to, $data, $actor, $amount, $commission, $date, $note): CashMovement {
            $this->assertActive($this->ledger->lock([$from->id, $to->id]));

            if (($existing = $this->existing((string) $data['idempotency_key'])) !== null) {
                return $existing;
            }

            $suffix = $note === '' ? '' : ' · '.$note;
            $out = $this->ledger->post([new CashEntry($from->id, CashMovementType::TransferOut, Decimal::neg($amount, 2), $date, '→ '.$to->name.$suffix, idempotencyKey: (string) $data['idempotency_key'])], $actor)[0];
            $this->ledger->post([new CashEntry($to->id, CashMovementType::TransferIn, $amount, $date, '← '.$from->name.$suffix, self::TRANSFER_SOURCE, $out->id)], $actor);

            if (! Decimal::isZero($commission)) {
                $this->ledger->post([new CashEntry($from->id, CashMovementType::Expense, Decimal::neg($commission, 2), $date, 'Komisyon → '.$to->name.$suffix)], $actor, errorField: 'commission');
            }

            $this->activity->log('accounting.cash_transfer', $from, null, ['movement_id' => $out->id, 'to' => $to->id, 'amount' => $amount, 'commission' => $commission], $actor);

            return $out;
        });
    }

    /** Elle girilen hareketi veya transferi (iki ayağıyla) ters kayıtla geri alır. */
    public function reverse(CashMovement $movement, string $reason, Employee $actor): void
    {
        $reason = AccountingInput::description($reason, 'reason', 'Gerekçe yazın.');

        if ($movement->reversal_of_id !== null || ! $movement->movement_type->isReversibleHere()) {
            throw new BusinessRuleViolation('Bu hareket buradan geri alınamaz; tahsilat ve ödemeleri kendi kaydından iptal edin.');
        }

        $legs = match ($movement->movement_type) {
            CashMovementType::TransferIn => CashMovement::query()->whereIn('id', [$movement->id, $movement->source_id])->get()->all(),
            CashMovementType::TransferOut => CashMovement::query()->whereKey($movement->id)->orWhere(fn ($q) => $q->where('source_type', self::TRANSFER_SOURCE)->where('source_id', $movement->id)->whereNull('reversal_of_id'))->get()->all(),
            default => [$movement],
        };

        foreach ($legs as $leg) {
            if (! $leg->account()->firstOrFail()->isVisibleTo($actor)) {
                throw new BusinessRuleViolation('Transferin diğer hesabı başka bir şubede; geri almayı işletme sahibi veya yöneticisi yapabilir.');
            }
        }

        DB::connection(TenantContext::CONNECTION)->transaction(function () use ($movement, $legs, $reason, $actor): void {
            $this->ledger->lock(array_map(fn (CashMovement $m) => (int) $m->cash_account_id, $legs));

            if (CashMovement::query()->whereIn('reversal_of_id', array_map(fn (CashMovement $m) => $m->id, $legs))->exists()) {
                throw new BusinessRuleViolation('Bu hareketin ters kaydı zaten var.');
            }

            $this->ledger->post(array_values(array_map(fn (CashMovement $m) => $this->ledger->reversalEntry($m, 'Ters kayıt: '.$reason), $legs)), $actor, errorField: 'form');
            $this->activity->log('accounting.cash_entry_reversed', $movement->account, null, ['movement_id' => $movement->id, 'reason' => $reason], $actor);
        });
    }

    private function existing(string $key): ?CashMovement
    {
        return CashMovement::query()->where('idempotency_key', $key)->first();
    }

    /** @param  array<int, CashAccount>  $accounts */
    private function assertActive(array $accounts): void
    {
        foreach ($accounts as $account) {
            if (! $account->is_active) {
                throw new BusinessRuleViolation("{$account->name} hesabı pasif.");
            }
        }
    }

    private static function iban(mixed $value): ?string
    {
        $iban = strtoupper((string) preg_replace('/\s+/', '', (string) $value));

        if ($iban === '') {
            return null;
        }

        // TR IBAN: 26 karakter ve mod-97 denetimi.
        $digits = preg_match('/^TR\d{24}$/', $iban) === 1 ? substr($iban, 4).'2927'.substr($iban, 2, 2) : null;

        if ($digits === null || bcmod($digits, '97') !== '1') {
            throw new BusinessRuleViolation('Geçerli bir TR IBAN yazın.', 'iban');
        }

        return $iban;
    }
}
