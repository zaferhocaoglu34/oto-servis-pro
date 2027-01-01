<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Accounting\Enums\CurrentAccountType;
use App\Modules\Accounting\Enums\TransactionType;
use App\Modules\Accounting\Support\PaymentService;
use App\Modules\Accounting\Support\ServicePostings;
use App\Modules\Accounting\Support\SupplierPostings;
use App\Modules\Core\Support\Decimal;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Bugünkü alacak ve borçların yaşı. Ters kaydı yazılmış hareketler birbirini götürdüğü için okunmaz. Her hesabın
 * grup toplamı cari bakiyesine eşittir.
 */
class DebtAging
{
    private const CHUNK = 500;

    /** @var array<string, array<string, int>> */
    private array $ages = [];

    /**
     * Bize borçlu müşteriler, borcu en yüksek olan önce. Servis borcunun yaşı servisin kapandığı günden sayılır;
     * revizyon borcu yenilese de yaş değişmez.
     *
     * @return list<array{code: string, name: string, phone: string|null, total: string, oldest: int, d30: string, d60: string, d90: string, older: string}>
     */
    public function receivables(): array
    {
        $today = ReportPeriod::today();
        $result = [];

        $this->accounts(CurrentAccountType::Customer, '>')->leftJoin('customers as c', 'c.id', '=', 'a.customer_id')
            ->select(['a.id', 'a.code', 'a.name', 'a.balance', 'c.phone'])
            ->chunkById(self::CHUNK, function ($accounts) use (&$result, $today): void {
                $entries = $this->entries($accounts->pluck('id')->all(), ServicePostings::SOURCE, ReportPeriod::daySql('COALESCE(o.closed_at, t.transaction_date)'), 'o.closed_at', fn (Builder $q) => $q
                    ->leftJoin('service_orders as o', fn ($join) => $join->on('o.id', '=', 't.source_id')->where('t.source_type', ServicePostings::SOURCE)));

                foreach ($accounts as $account) {
                    [$debts, $refunds, $linked, $pool] = [[], [], [], '0.00'];

                    foreach ($entries[$account->id] ?? [] as $e) {
                        if (! Decimal::isZero((string) $e->credit)) {
                            if ($e->service_order_id !== null) {
                                $linked[(int) $e->service_order_id] = Decimal::add($linked[(int) $e->service_order_id] ?? '0', (string) $e->credit, 2);
                            } else {
                                $pool = Decimal::add($pool, (string) $e->credit, 2);
                            }

                            continue;
                        }

                        $debt = ['date' => (string) $e->day, 'amount' => (string) $e->debit, 'key' => $e->document_id === null ? null : (int) $e->document_id];
                        $e->transaction_type === TransactionType::Refund->value ? $refunds[] = $debt : $debts[] = $debt;
                    }

                    $row = ['code' => (string) $account->code, 'name' => (string) $account->name, 'phone' => $account->phone, 'total' => (string) $account->balance, 'oldest' => 0, 'd30' => '0.00', 'd60' => '0.00', 'd90' => '0.00', 'older' => '0.00'];

                    foreach (DebtAllocator::remaining($debts, $linked, $pool, $refunds) as $debt) {
                        $age = $this->daysBetween($debt['date'], $today);
                        $group = match (true) {
                            $age <= 30 => 'd30',
                            $age <= 60 => 'd60',
                            $age <= 90 => 'd90',
                            default => 'older',
                        };
                        $row[$group] = Decimal::add($row[$group], $debt['amount'], 2);
                        $row['oldest'] = max($row['oldest'], $age);
                    }

                    $result[] = $row;
                }
            }, 'a.id', 'id');

        usort($result, fn (array $a, array $b): int => Decimal::cmp($b['total'], $a['total']) ?: $a['code'] <=> $b['code']);

        return $result;
    }

    /**
     * Borçlu olduğumuz tedarikçiler. Ödemeler faturaya bağlı olmadığı için vadesi (yoksa tarihi) en eski borçtan düşülür.
     *
     * @return list<array{code: string, name: string, total: string, none: string, upcoming: string, late30: string, late: string}>
     */
    public function payables(): array
    {
        $today = ReportPeriod::today();
        $result = [];

        $this->accounts(CurrentAccountType::Supplier, '<')->select(['a.id', 'a.code', 'a.name', 'a.balance'])
            ->chunkById(self::CHUNK, function ($accounts) use (&$result, $today): void {
                $entries = $this->entries($accounts->pluck('id')->all(), SupplierPostings::SOURCE, 'COALESCE(p.due_date, '.ReportPeriod::daySql('t.transaction_date').')', 'p.due_date', fn (Builder $q) => $q
                    ->leftJoin('purchase_invoices as p', fn ($join) => $join->on('p.id', '=', 't.source_id')->where('t.source_type', SupplierPostings::SOURCE)));

                foreach ($accounts as $account) {
                    [$debts, $pool] = [[], '0.00'];

                    foreach ($entries[$account->id] ?? [] as $e) {
                        if (! Decimal::isZero((string) $e->debit)) {
                            $pool = Decimal::add($pool, (string) $e->debit, 2);

                            continue;
                        }

                        $debts[] = ['date' => (string) $e->day, 'amount' => (string) $e->credit, 'key' => null, 'due' => $e->document_date === null ? null : (string) $e->day];
                    }

                    $row = ['code' => (string) $account->code, 'name' => (string) $account->name, 'total' => Decimal::neg((string) $account->balance, 2), 'none' => '0.00', 'upcoming' => '0.00', 'late30' => '0.00', 'late' => '0.00'];

                    foreach (DebtAllocator::remaining($debts, [], $pool) as $debt) {
                        $late = $debt['due'] === null ? 0 : $this->daysBetween($debt['due'], $today);
                        $group = match (true) {
                            $debt['due'] === null => 'none',
                            $late <= 0 => 'upcoming',
                            $late <= 30 => 'late30',
                            default => 'late',
                        };
                        $row[$group] = Decimal::add($row[$group], $debt['amount'], 2);
                    }

                    $result[] = $row;
                }
            }, 'a.id', 'id');

        usort($result, fn (array $a, array $b): int => Decimal::cmp($b['total'], $a['total']) ?: $a['code'] <=> $b['code']);

        return $result;
    }

    /**
     * Ters yönde bakiyesi olan hesaplar: fazla ödemiş müşteri veya fazla ödediğimiz tedarikçi.
     *
     * @return list<array{code: string, name: string, total: string}>
     */
    public function opposite(CurrentAccountType $type): array
    {
        return $this->accounts($type, $type === CurrentAccountType::Customer ? '<' : '>')
            ->selectRaw('a.code, a.name, ABS(a.balance) AS total')->orderByDesc('total')->orderBy('a.code')->get()
            ->map(fn (object $r): array => ['code' => (string) $r->code, 'name' => (string) $r->name, 'total' => (string) $r->total])->all();
    }

    private function accounts(CurrentAccountType $type, string $sign): Builder
    {
        return DB::connection(TenantContext::CONNECTION)->table('current_accounts as a')->where('a.account_type', $type->value)->where('a.balance', $sign, 0);
    }

    /**
     * Ters kaydı olmayan hareketler, hesap bazında.
     *
     * @param  list<int>  $accountIds
     * @param  string  $day  borcun yaşının başladığı gün (Y-m-d) ifadesi; yalnız koddan gelir
     * @param  literal-string  $documentDate
     * @param  callable(Builder): mixed  $joinDocument
     * @return array<int, list<object>>
     */
    private function entries(array $accountIds, string $source, string $day, string $documentDate, callable $joinDocument): array
    {
        $query = DB::connection(TenantContext::CONNECTION)->table('account_transactions as t')
            ->leftJoin('account_transactions as r', 'r.reversal_of_id', '=', 't.id')
            ->leftJoin('payments as y', fn ($join) => $join->on('y.id', '=', 't.source_id')->where('t.source_type', PaymentService::SOURCE))
            ->whereIn('t.current_account_id', $accountIds)
            ->whereNull('t.reversal_of_id')->whereNull('r.id');
        $joinDocument($query);
        $entries = [];

        foreach ($query->orderBy('t.current_account_id')->orderBy('t.id')->selectRaw("t.current_account_id, t.transaction_type, {$day} AS day, t.debit, t.credit, y.service_order_id, {$documentDate} AS document_date, IF(t.source_type = ?, t.source_id, NULL) AS document_id", [$source])->get() as $row) {
            $entries[(int) $row->current_account_id][] = $row;
        }

        return $entries;
    }

    /** Binlerce satırda aynı günler tekrar eder; gün farkı bir kez hesaplanır. */
    private function daysBetween(string $date, Carbon $today): int
    {
        return $this->ages[$today->toDateString()][$date] ??= (int) round(Carbon::parse($date, ReportPeriod::TIMEZONE)->diffInDays($today));
    }
}
