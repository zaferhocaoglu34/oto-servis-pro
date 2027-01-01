<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Accounting\Enums\CashAccountType;
use App\Modules\Accounting\Enums\CashMovementType;
use App\Modules\Accounting\Enums\PaymentMethod;
use App\Modules\Accounting\Support\PaymentService;
use App\Modules\Core\Support\Decimal;
use App\Modules\Reporting\Support\Report;
use App\Modules\Reporting\Support\ReportCard;
use App\Modules\Reporting\Support\ReportColumn;
use App\Modules\Reporting\Support\ReportFilters;
use App\Modules\Reporting\Support\ReportPeriod;
use App\Modules\Reporting\Support\ReportResult;
use App\Modules\Reporting\Support\ReportTable;
use App\Modules\Reporting\Support\ValueType;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Tahsilat ve kasa. Kaynak kasa defteridir: açılış + giriş − çıkış = kapanış. İptal edilen tahsilat alındığı gün giriş,
 * iptal edildiği gün çıkış görünür. Tek gün seçilince gün sonu dökümü olur.
 */
class CashReport implements Report
{
    public function key(): string
    {
        return 'kasa';
    }

    public function title(): string
    {
        return 'Tahsilat ve kasa';
    }

    public function description(): string
    {
        return 'Nakit, kart ve havale tahsilatları, iade, ödeme ve giderler; hesapların açılış ve kapanışı. Tek gün seçilirse gün sonu dökümüdür.';
    }

    public function permissions(): array
    {
        return ['rapor.finans'];
    }

    public function usesPeriod(): bool
    {
        return true;
    }

    public function usesBranch(): bool
    {
        return true;
    }

    public function build(ReportFilters $filters): ReportResult
    {
        $types = $this->byType($filters);
        $accounts = $this->accounts($filters);
        $net = fn (CashMovementType $t): string => $types[$t->value]['net'] ?? '0.00';
        $month = $filters->period->byMonth();
        $label = $month ? 'Ay' : 'Gün';
        $tables = [
            $this->methods($filters),
            new ReportTable('Hesaplara göre', [
                new ReportColumn('name', 'Hesap'), new ReportColumn('type', 'Tür'), new ReportColumn('branch', 'Şube'),
                new ReportColumn('opening', 'Açılış', ValueType::Money), new ReportColumn('in', 'Giriş', ValueType::Money),
                new ReportColumn('out', 'Çıkış', ValueType::Money), new ReportColumn('closing', 'Kapanış', ValueType::Money),
            ], $accounts, ['name' => 'Toplam'] + self::sum($accounts, ['opening', 'in', 'out', 'closing']), 'Hesaplar arası transfer bir hesapta çıkış, diğerinde giriştir.'),
            new ReportTable('Hareket türüne göre', [
                new ReportColumn('name', 'Tür'), new ReportColumn('in', 'Giriş', ValueType::Money),
                new ReportColumn('out', 'Çıkış', ValueType::Money), new ReportColumn('net', 'Net', ValueType::Money),
            ], array_values($types), ['name' => 'Toplam'] + self::sum(array_values($types), ['in', 'out', 'net']), 'İptaller kendi türünün ters yönünde, iptal edildiği günde yer alır.'),
        ];

        if ($filters->period->isSingleDay()) {
            $tables[] = $this->movements($filters);
        } else {
            $data = $this->grouped($filters, $filters->period->bucketSql('m.movement_date'));
            $rows = [];
            foreach ($filters->period->buckets() as $key => $name) {
                $rows[] = ['name' => $name] + ($data[$key] ?? ['in' => '0.00', 'out' => '0.00', 'net' => '0.00']);
            }
            $tables[] = new ReportTable($month ? 'Aya göre' : 'Güne göre', [
                new ReportColumn('name', $label), new ReportColumn('in', 'Giriş', ValueType::Money),
                new ReportColumn('out', 'Çıkış', ValueType::Money), new ReportColumn('net', 'Net', ValueType::Money),
            ], $rows, ['name' => 'Toplam'] + self::sum($rows, ['in', 'out', 'net']));
        }

        return new ReportResult([
            new ReportCard('Tahsilat', $net(CashMovementType::Collection), ValueType::Money, 'İptaller düşülmüş'),
            new ReportCard('Para iadesi', Decimal::neg($net(CashMovementType::Refund), 2)),
            new ReportCard('Tedarikçi ödemesi', Decimal::neg($net(CashMovementType::SupplierPayment), 2)),
            new ReportCard('Gider', Decimal::neg($net(CashMovementType::Expense), 2)),
            new ReportCard('Dönem sonu bakiye', self::sum($accounts, ['closing'])['closing'], ValueType::Money, Decimal::forDisplay((string) count($accounts)).' hesap'),
        ], $tables, ['Tahsilat ciro değildir: kapora ve eski borç ödemeleri de buradadır. Ciro için Ciro ve kâr raporuna bakın.']);
    }

    private function movementsIn(ReportFilters $filters): Builder
    {
        return $filters->branches(DB::connection(TenantContext::CONNECTION)->table('cash_accounts as k'), 'k.branch_id')
            ->join('cash_movements as m', 'm.cash_account_id', '=', 'k.id')
            ->where('m.movement_date', '>=', $filters->period->start())->where('m.movement_date', '<', $filters->period->end());
    }

    /**
     * @param  literal-string  $group
     * @return array<string, array{in: string, out: string, net: string}>
     */
    private function grouped(ReportFilters $filters, string $group): array
    {
        $result = [];

        foreach ($this->movementsIn($filters)->selectRaw("{$group} AS bucket, SUM(GREATEST(m.amount, 0)) AS cash_in, -SUM(LEAST(m.amount, 0)) AS cash_out, SUM(m.amount) AS net")->groupBy('bucket')->get() as $r) {
            $result[(string) $r->bucket] = ['in' => (string) $r->cash_in, 'out' => (string) $r->cash_out, 'net' => (string) $r->net];
        }

        return $result;
    }

    /** @return array<string, array{name: string, in: string, out: string, net: string}> */
    private function byType(ReportFilters $filters): array
    {
        $data = $this->grouped($filters, 'm.movement_type');
        $result = [];

        foreach (CashMovementType::cases() as $type) {
            if (isset($data[$type->value])) {
                $result[$type->value] = ['name' => $type->label()] + $data[$type->value];
            }
        }

        return $result;
    }

    private function methods(ReportFilters $filters): ReportTable
    {
        $data = $this->movementsIn($filters)->join('payments as y', 'y.id', '=', 'm.source_id')->where('m.source_type', PaymentService::SOURCE)
            ->selectRaw('y.method, SUM(CASE WHEN m.movement_type = ? AND m.reversal_of_id IS NULL THEN m.amount ELSE 0 END) AS collected,
                -SUM(CASE WHEN m.movement_type = ? AND m.reversal_of_id IS NOT NULL THEN m.amount ELSE 0 END) AS cancelled,
                -SUM(CASE WHEN m.movement_type = ? THEN m.amount ELSE 0 END) AS refunded,
                -SUM(CASE WHEN m.movement_type = ? THEN m.amount ELSE 0 END) AS paid, SUM(m.amount) AS net',
                [CashMovementType::Collection->value, CashMovementType::Collection->value, CashMovementType::Refund->value, CashMovementType::SupplierPayment->value])
            ->groupBy('y.method')->get()->keyBy('method');
        $rows = array_map(fn (PaymentMethod $m): array => [
            'name' => $m->label(), 'collected' => (string) ($data[$m->value]->collected ?? '0.00'), 'cancelled' => (string) ($data[$m->value]->cancelled ?? '0.00'),
            'refunded' => (string) ($data[$m->value]->refunded ?? '0.00'), 'paid' => (string) ($data[$m->value]->paid ?? '0.00'), 'net' => (string) ($data[$m->value]->net ?? '0.00'),
        ], PaymentMethod::cases());

        return new ReportTable('Ödeme şekline göre', [
            new ReportColumn('name', 'Ödeme şekli'), new ReportColumn('collected', 'Tahsilat', ValueType::Money), new ReportColumn('cancelled', 'İptal edilen tahsilat', ValueType::Money),
            new ReportColumn('refunded', 'Para iadesi', ValueType::Money), new ReportColumn('paid', 'Tedarikçi ödemesi', ValueType::Money), new ReportColumn('net', 'Net', ValueType::Money),
        ], $rows, ['name' => 'Toplam'] + self::sum($rows, ['collected', 'cancelled', 'refunded', 'paid', 'net']));
    }

    /** @return list<array<string, string>> */
    private function accounts(ReportFilters $filters): array
    {
        [$start, $end] = [$filters->period->start(), $filters->period->end()];
        $rows = $filters->branches(DB::connection(TenantContext::CONNECTION)->table('cash_accounts as k'), 'k.branch_id')
            ->join('branches as b', 'b.id', '=', 'k.branch_id')
            ->leftJoin('cash_movements as m', fn ($join) => $join->on('m.cash_account_id', '=', 'k.id')->where('m.movement_date', '<', $end))
            ->selectRaw('k.id, k.name, k.account_type, b.name AS branch, COALESCE(SUM(CASE WHEN m.movement_date < ? THEN m.amount ELSE 0 END), 0) AS opening,
                COALESCE(SUM(CASE WHEN m.movement_date >= ? THEN GREATEST(m.amount, 0) ELSE 0 END), 0) AS cash_in,
                COALESCE(-SUM(CASE WHEN m.movement_date >= ? THEN LEAST(m.amount, 0) ELSE 0 END), 0) AS cash_out, COALESCE(SUM(m.amount), 0) AS closing', [$start, $start, $start])
            ->groupBy('k.id', 'k.name', 'k.account_type', 'b.name')->orderBy('b.name')->orderBy('k.name')->orderBy('k.id')->get();

        return $rows->map(fn (object $r): array => [
            'name' => (string) $r->name, 'type' => CashAccountType::from($r->account_type)->label(), 'branch' => (string) $r->branch,
            'opening' => (string) $r->opening, 'in' => (string) $r->cash_in, 'out' => (string) $r->cash_out, 'closing' => (string) $r->closing,
        ])->all();
    }

    /** Gün sonu: o günün bütün hareketleri. */
    private function movements(ReportFilters $filters): ReportTable
    {
        $rows = $this->movementsIn($filters)
            ->leftJoin('payments as y', fn ($join) => $join->on('y.id', '=', 'm.source_id')->where('m.source_type', PaymentService::SOURCE))
            ->leftJoin('current_accounts as a', 'a.id', '=', 'y.current_account_id')
            ->orderBy('m.movement_date')->orderBy('m.id')
            ->selectRaw(ReportPeriod::localSql('m.movement_date', '%H:%i').' AS hour, k.name AS account, m.movement_type, m.reversal_of_id, m.amount, m.description, y.payment_no, a.name AS party')->get()
            ->map(fn (object $r): array => [
                'hour' => (string) $r->hour, 'account' => (string) $r->account,
                'type' => CashMovementType::from($r->movement_type)->label().($r->reversal_of_id === null ? '' : ' (iptal)'),
                'party' => $r->party, 'detail' => implode(' · ', array_filter([$r->payment_no, $r->description])), 'amount' => (string) $r->amount,
            ])->all();

        return new ReportTable('Günün hareketleri', [
            new ReportColumn('hour', 'Saat'), new ReportColumn('account', 'Hesap'), new ReportColumn('type', 'Tür'),
            new ReportColumn('party', 'Cari'), new ReportColumn('detail', 'Açıklama'), new ReportColumn('amount', 'Tutar', ValueType::Money),
        ], $rows, ['hour' => 'Toplam'] + self::sum($rows, ['amount']), 'Girişler artı, çıkışlar eksidir.');
    }

    /**
     * @param  list<array<string, string|null>>  $rows
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    private static function sum(array $rows, array $keys): array
    {
        $sum = array_fill_keys($keys, '0.00');

        foreach ($rows as $row) {
            foreach ($keys as $key) {
                $sum[$key] = Decimal::add($sum[$key], (string) $row[$key], 2);
            }
        }

        return $sum;
    }
}
