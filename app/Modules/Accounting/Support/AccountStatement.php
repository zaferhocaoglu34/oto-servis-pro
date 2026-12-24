<?php

namespace App\Modules\Accounting\Support;

use App\Modules\Accounting\Models\AccountTransaction;
use App\Modules\Accounting\Models\CurrentAccount;
use App\Modules\Core\Support\Decimal;
use Illuminate\Support\Carbon;

/**
 * Tarih aralıklı ekstre. Hareketler işlem tarihine göre sıralanır ve bakiye bu sırayla yeniden yürütülür;
 * sonradan girilen geçmiş tarihli hareket kendi gününde görünür.
 */
class AccountStatement
{
    /**
     * @param  string  $from  Y-m-d (İstanbul)
     * @param  string  $to  Y-m-d (İstanbul), dahil
     * @return array{opening: string, closing: string, debit: string, credit: string, rows: list<array{transaction: AccountTransaction, balance: string}>}
     */
    public function build(CurrentAccount $account, string $from, string $to): array
    {
        $start = Carbon::parse($from, AccountingInput::TIMEZONE)->startOfDay()->utc();
        $end = Carbon::parse($to, AccountingInput::TIMEZONE)->addDay()->startOfDay()->utc();
        $query = fn () => AccountTransaction::query()->where('current_account_id', $account->id);

        $opening = Decimal::round((string) ($query()->where('transaction_date', '<', $start)->selectRaw('COALESCE(SUM(debit - credit), 0) AS total')->value('total') ?? '0'), 2);
        $balance = $opening;
        $debit = '0.00';
        $credit = '0.00';
        $rows = [];

        foreach ($query()->with(['reversal', 'creator'])->where('transaction_date', '>=', $start)->where('transaction_date', '<', $end)->orderBy('transaction_date')->orderBy('id')->get() as $transaction) {
            $debit = Decimal::add($debit, (string) $transaction->debit, 2);
            $credit = Decimal::add($credit, (string) $transaction->credit, 2);
            $balance = Decimal::add($balance, Decimal::sub((string) $transaction->debit, (string) $transaction->credit, 2), 2);
            $rows[] = ['transaction' => $transaction, 'balance' => $balance];
        }

        return ['opening' => $opening, 'closing' => $balance, 'debit' => $debit, 'credit' => $credit, 'rows' => $rows];
    }
}
