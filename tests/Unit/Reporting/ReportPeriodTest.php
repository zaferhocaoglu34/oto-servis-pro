<?php

namespace Tests\Unit\Reporting;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Reporting\Support\ReportPeriod;
use App\Modules\Reporting\Support\ValueType;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReportPeriodTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_bounds_are_istanbul_days_in_utc(): void
    {
        $period = ReportPeriod::of('2027-03-01', '2027-03-31');
        $this->assertSame(['2027-02-28 21:00:00', '2027-03-31 21:00:00', 31, false], [$period->start(), $period->end(), $period->days(), $period->byMonth()]);
        $this->assertSame(['2027-01' => '01.2027', '2027-02' => '02.2027'], ReportPeriod::of('2027-01-15', '2027-02-20')->buckets());
    }

    /** @return array<string, array{string, string, string, string}> */
    public static function previousPeriods(): array
    {
        return [
            'tek gün' => ['2027-03-01', '2027-03-01', '2027-02-28', '2027-02-28'],
            'ayın ilk günleri' => ['2027-03-01', '2027-03-15', '2027-02-01', '2027-02-15'],
            'tam ay' => ['2027-03-01', '2027-03-31', '2027-02-01', '2027-02-28'],
            'kısa aydan uzun aya' => ['2027-02-01', '2027-02-28', '2027-01-01', '2027-01-31'],
            'yıl başından' => ['2027-01-01', '2027-05-10', '2026-01-01', '2026-05-10'],
            'tam yıl' => ['2026-01-01', '2026-12-31', '2025-01-01', '2025-12-31'],
            'serbest aralık' => ['2027-03-10', '2027-03-19', '2027-02-28', '2027-03-09'],
        ];
    }

    #[DataProvider('previousPeriods')]
    public function test_previous_period(string $from, string $to, string $expectedFrom, string $expectedTo): void
    {
        $previous = ReportPeriod::of($from, $to)->previous();
        $this->assertSame([$expectedFrom, $expectedTo], [$previous->from->toDateString(), $previous->to->toDateString()]);
    }

    public function test_limits_and_today_after_midnight(): void
    {
        // UTC'de hâlâ 31 Aralık, Türkiye'de 1 Ocak.
        Carbon::setTestNow('2026-12-31 22:30:00');
        $this->assertSame(['2027-01-01', '2027-01-01'], [ReportPeriod::currentMonth()->from->toDateString(), ReportPeriod::currentMonth()->to->toDateString()]);
        $this->assertSame(['2026-12-01', '2026-12-01'], [ReportPeriod::lastMonthToDate()->from->toDateString(), ReportPeriod::lastMonthToDate()->to->toDateString()]);
        $this->assertSame('2026-08-01', ReportPeriod::lastMonths(6)->from->toDateString());
        $this->assertSame(366, ReportPeriod::of('2028-01-01', '2028-12-31')->days());

        foreach ([['2027-02-02', '2027-02-01'], ['2026-01-01', '2027-06-01']] as [$from, $to]) {
            try {
                ReportPeriod::of($from, $to);
                $this->fail('Geçersiz dönem kabul edildi.');
            } catch (BusinessRuleViolation $e) {
                $this->assertSame('bas', $e->field);
            }
        }
    }

    public function test_values_are_formatted_in_turkish(): void
    {
        $this->assertSame(['1.234,50 TL', '-%12,5', '2,5 gün', '05.03.2027', '—', '1.234'], [
            ValueType::Money->format('1234.5'), ValueType::Percent->format('-12.5'), ValueType::Days->format('2.5'),
            ValueType::Date->format('2027-03-05'), ValueType::Text->format(null), ValueType::Count->format('1234'),
        ]);
    }
}
