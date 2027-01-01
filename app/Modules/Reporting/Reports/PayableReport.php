<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Accounting\Enums\CurrentAccountType;
use App\Modules\Core\Support\Decimal;
use App\Modules\Reporting\Support\DebtAging;
use App\Modules\Reporting\Support\Report;
use App\Modules\Reporting\Support\ReportCard;
use App\Modules\Reporting\Support\ReportColumn;
use App\Modules\Reporting\Support\ReportFilters;
use App\Modules\Reporting\Support\ReportResult;
use App\Modules\Reporting\Support\ReportTable;
use App\Modules\Reporting\Support\ValueType;

/** Bugün borçlu olduğumuz tedarikçiler ve vadeleri. Alış tutarı gösterdiği için maliyet iznini de ister. */
class PayableReport implements Report
{
    private const AMOUNTS = ['none', 'upcoming', 'late30', 'late', 'total'];

    public function __construct(private readonly DebtAging $aging) {}

    public function key(): string
    {
        return 'tedarikci';
    }

    public function title(): string
    {
        return 'Tedarikçi borçları';
    }

    public function description(): string
    {
        return 'Borçlu olduğumuz tedarikçiler: vadesi gelmemiş ve vadesi geçmiş tutarlar.';
    }

    public function permissions(): array
    {
        return ['rapor.finans', 'maliyet.goruntule'];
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

        foreach ($this->aging->payables() as $r) {
            foreach (self::AMOUNTS as $key) {
                $sum[$key] = Decimal::add($sum[$key], $r[$key], 2);
            }
            $rows[] = ['url' => route('panel.accounting.accounts.show', ['account' => $r['code']])] + $r;
        }

        $credits = array_map(fn (array $r): array => ['url' => route('panel.accounting.accounts.show', ['account' => $r['code']])] + $r, $this->aging->opposite(CurrentAccountType::Supplier));
        $creditSum = array_reduce($credits, fn (string $s, array $r): string => Decimal::add($s, $r['total'], 2), '0.00');

        return new ReportResult([
            new ReportCard('Toplam borç', $sum['total'], ValueType::Money, Decimal::forDisplay((string) count($rows)).' tedarikçi'),
            new ReportCard('Vadesi geçmiş', Decimal::add($sum['late30'], $sum['late'], 2)),
            new ReportCard('Vadesi gelmemiş', $sum['upcoming']),
        ], [
            new ReportTable('Borçlu olduğumuz tedarikçiler', [
                new ReportColumn('name', 'Tedarikçi'), new ReportColumn('code', 'Cari kodu'),
                new ReportColumn('upcoming', 'Vadesi gelmemiş', ValueType::Money), new ReportColumn('late30', '1–30 gün geçmiş', ValueType::Money),
                new ReportColumn('late', '30 günden çok geçmiş', ValueType::Money), new ReportColumn('none', 'Vade yazılmamış', ValueType::Money),
                new ReportColumn('total', 'Toplam', ValueType::Money),
            ], $rows, ['name' => 'Toplam'] + $sum, empty: 'Tedarikçiye borç yok.', linkPermission: 'cari.goruntule'),
            new ReportTable('Bize borçlu tedarikçiler', [new ReportColumn('name', 'Tedarikçi'), new ReportColumn('code', 'Cari kodu'), new ReportColumn('total', 'Tutar', ValueType::Money)],
                $credits, ['name' => 'Toplam', 'total' => $creditSum], 'Fazla ödeme veya avans.', empty: 'Bize borçlu tedarikçi yok.', linkPermission: 'cari.goruntule'),
        ], ['Ödemeler faturaya bağlı olmadığı için vadesi en eski olan borçtan düşülür; vadesi yazılmamış faturada alış tarihi esas alınır.']);
    }
}
