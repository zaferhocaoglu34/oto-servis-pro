<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Accounting\Enums\CurrentAccountType;
use App\Modules\Core\Support\Decimal;
use App\Modules\Customer\Support\PhoneNumber;
use App\Modules\Reporting\Support\DebtAging;
use App\Modules\Reporting\Support\Report;
use App\Modules\Reporting\Support\ReportCard;
use App\Modules\Reporting\Support\ReportColumn;
use App\Modules\Reporting\Support\ReportFilters;
use App\Modules\Reporting\Support\ReportResult;
use App\Modules\Reporting\Support\ReportTable;
use App\Modules\Reporting\Support\ValueType;

/** Bugün bize borçlu müşteriler ve borçlarının yaşı. Cari hesap işletme geneli olduğu için şube seçilmez. */
class ReceivableReport implements Report
{
    private const AMOUNTS = ['d30', 'd60', 'd90', 'older', 'total'];

    public function __construct(private readonly DebtAging $aging) {}

    public function key(): string
    {
        return 'alacak';
    }

    public function title(): string
    {
        return 'Müşteri alacakları';
    }

    public function description(): string
    {
        return 'Bize borçlu müşteriler ve borçlarının yaşı: 0–30, 31–60, 61–90 ve 90 günden eski.';
    }

    public function permissions(): array
    {
        return ['rapor.finans'];
    }

    public function usesPeriod(): bool
    {
        return false;
    }

    public function usesBranch(): bool
    {
        return false;
    }

    public function build(ReportFilters $filters): ReportResult
    {
        $sum = array_fill_keys(self::AMOUNTS, '0.00');
        $rows = [];

        foreach ($this->aging->receivables() as $r) {
            foreach (self::AMOUNTS as $key) {
                $sum[$key] = Decimal::add($sum[$key], $r[$key], 2);
            }
            $phone = $filters->seesPhones && $r['phone'] !== null ? PhoneNumber::format($r['phone']) : null;
            $rows[] = ['url' => route('panel.accounting.accounts.show', ['account' => $r['code']]), 'phone' => $phone, 'oldest' => (string) $r['oldest']] + array_diff_key($r, ['phone' => 1, 'oldest' => 1]);
        }

        $credits = array_map(fn (array $r): array => ['url' => route('panel.accounting.accounts.show', ['account' => $r['code']])] + $r, $this->aging->opposite(CurrentAccountType::Customer));
        $creditSum = array_reduce($credits, fn (string $s, array $r): string => Decimal::add($s, $r['total'], 2), '0.00');
        $columns = [new ReportColumn('name', 'Müşteri'), new ReportColumn('code', 'Cari kodu')];

        if ($filters->seesPhones) {
            $columns[] = new ReportColumn('phone', 'Telefon');
        }

        array_push($columns,
            new ReportColumn('d30', '0–30 gün', ValueType::Money), new ReportColumn('d60', '31–60 gün', ValueType::Money),
            new ReportColumn('d90', '61–90 gün', ValueType::Money), new ReportColumn('older', '90 günden eski', ValueType::Money),
            new ReportColumn('total', 'Toplam', ValueType::Money), new ReportColumn('oldest', 'En eski borç', ValueType::Days));

        return new ReportResult([
            new ReportCard('Toplam alacak', $sum['total'], ValueType::Money, Decimal::forDisplay((string) count($rows)).' müşteri'),
            new ReportCard('90 günden eski', $sum['older']),
            new ReportCard('Bizden alacaklı müşteriler', $creditSum, ValueType::Money, Decimal::forDisplay((string) count($credits)).' müşteri; alacaktan düşülmedi'),
        ], [
            new ReportTable('Borçlu müşteriler', $columns, $rows, ['name' => 'Toplam'] + $sum, empty: 'Bize borçlu müşteri yok.', linkPermission: 'cari.goruntule'),
            new ReportTable('Bizden alacaklı müşteriler', [new ReportColumn('name', 'Müşteri'), new ReportColumn('code', 'Cari kodu'), new ReportColumn('total', 'Alacağı', ValueType::Money)],
                $credits, ['name' => 'Toplam', 'total' => $creditSum], 'Kapora veya fazla ödeme.', empty: 'Bizden alacaklı müşteri yok.', linkPermission: 'cari.goruntule'),
        ], ['Borcun yaşı servisin kapandığı günden sayılır. Servise bağlı tahsilat önce o servisin borcunu kapatır; kalan ödemeler en eski borçtan düşülür. Bu dağıtım yalnız rapordadır, cari hesabı değiştirmez.']);
    }
}
