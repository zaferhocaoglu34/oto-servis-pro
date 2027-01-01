<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use Illuminate\Support\Carbon;

/**
 * Rapor dönemi. Günler Türkiye takvimine göredir ve iki uç da dahildir; sorgular için UTC sınırları verir.
 */
final readonly class ReportPeriod
{
    public const TIMEZONE = 'Europe/Istanbul';

    /** Türkiye 2016'dan beri sabit UTC+3'tür; MySQL'de saat dilimi tabloları yüklü olmayabileceği için fark olarak yazılır. */
    private const SQL_OFFSET = '+03:00';

    private const MAX_DAYS = 366;

    private function __construct(public Carbon $from, public Carbon $to) {}

    public static function of(string $from, string $to): self
    {
        $period = new self(self::day($from), self::day($to));

        if ($period->from->gt($period->to)) {
            throw new BusinessRuleViolation('Başlangıç tarihi bitiş tarihinden sonra olamaz.', 'bas');
        }

        if ($period->days() > self::MAX_DAYS) {
            throw new BusinessRuleViolation('Bir raporda en çok 1 yıl seçilebilir.', 'bas');
        }

        return $period;
    }

    public static function currentMonth(): self
    {
        $today = self::today();

        return new self($today->copy()->startOfMonth(), $today);
    }

    public static function todayOnly(): self
    {
        return new self(self::today(), self::today());
    }

    /** Geçen ayın bugüne kadarki günleri; genel bakıştaki "bu ay" karşılaştırması. Ayın ilk gününde de doğru çalışır. */
    public static function lastMonthToDate(): self
    {
        $day = self::today()->subMonthNoOverflow();

        return new self($day->copy()->startOfMonth(), $day);
    }

    /** İçinde bulunulan ayla birlikte son aylar. */
    public static function lastMonths(int $months): self
    {
        $today = self::today();

        return new self($today->copy()->startOfMonth()->subMonthsNoOverflow($months - 1), $today);
    }

    /** @return list<array{label: string, from: string, to: string}> */
    public static function presets(): array
    {
        $today = self::today();
        $lastMonth = $today->copy()->subMonthNoOverflow();
        $ranges = [
            'Bugün' => [$today, $today],
            'Bu ay' => [$today->copy()->startOfMonth(), $today],
            'Geçen ay' => [$lastMonth->copy()->startOfMonth(), $lastMonth->copy()->endOfMonth()],
            'Bu yıl' => [$today->copy()->startOfYear(), $today],
            'Geçen yıl' => [$today->copy()->subYear()->startOfYear(), $today->copy()->subYear()->endOfYear()],
        ];
        $presets = [];

        foreach ($ranges as $label => [$from, $to]) {
            $presets[] = ['label' => $label, 'from' => $from->toDateString(), 'to' => $to->toDateString()];
        }

        return $presets;
    }

    public static function today(): Carbon
    {
        return now(self::TIMEZONE)->startOfDay();
    }

    /** İlk günün başlangıcı, UTC. */
    public function start(): string
    {
        return $this->from->copy()->utc()->format('Y-m-d H:i:s');
    }

    /** Son günün ertesi, UTC; sorgularda "küçüktür" ile kullanılır. */
    public function end(): string
    {
        return $this->to->copy()->addDay()->utc()->format('Y-m-d H:i:s');
    }

    public function days(): int
    {
        return (int) round($this->from->diffInDays($this->to)) + 1;
    }

    public function isSingleDay(): bool
    {
        return $this->days() === 1;
    }

    public function label(): string
    {
        $from = $this->from->format('d.m.Y');

        return $this->isSingleDay() ? $from : $from.' – '.$this->to->format('d.m.Y');
    }

    /**
     * Karşılaştırma dönemi. Ay başından başlayan dönem bir önceki ayların aynı günleriyle, yıl başından başlayıp
     * ocak ayını aşan dönem geçen yılın aynı günleriyle, diğerleri hemen önceki eşit uzunlukta dönemle karşılaştırılır.
     */
    public function previous(): self
    {
        if ($this->from->day !== 1 || $this->isSingleDay()) {
            return new self($this->from->copy()->subDays($this->days()), $this->from->copy()->subDay());
        }

        $sameYear = $this->from->year === $this->to->year;
        $months = $this->from->month === 1 && $sameYear && $this->to->month > 1
            ? 12
            : ($this->to->year - $this->from->year) * 12 + $this->to->month - $this->from->month + 1;
        $to = $this->to->copy()->subMonthsNoOverflow($months);

        if ($this->to->isLastOfMonth()) {
            $to = $to->endOfMonth()->startOfDay();
        }

        return new self($this->from->copy()->subMonthsNoOverflow($months), $to);
    }

    public function byMonth(): bool
    {
        return $this->days() > 31;
    }

    /** UTC sütununu Türkiye gününe veya ayına çeviren SQL ifadesi (Y-m-d ya da Y-m). Sütun adı yalnız koddan gelir. */
    public function bucketSql(string $column): string
    {
        return $this->byMonth() ? self::localSql($column, '%Y-%m') : self::daySql($column);
    }

    /** UTC sütununun Türkiye günü (Y-m-d). */
    public static function daySql(string $column): string
    {
        return self::localSql($column, '%Y-%m-%d');
    }

    public static function localSql(string $column, string $format): string
    {
        return "DATE_FORMAT(CONVERT_TZ({$column}, '+00:00', '".self::SQL_OFFSET."'), '{$format}')";
    }

    /** @return array<string, string> Dönemdeki bütün günler veya aylar: anahtar => gösterim */
    public function buckets(): array
    {
        $buckets = [];
        $cursor = $this->byMonth() ? $this->from->copy()->startOfMonth() : $this->from->copy();

        while ($cursor->lte($this->to)) {
            $buckets[$cursor->format($this->byMonth() ? 'Y-m' : 'Y-m-d')] = $cursor->format($this->byMonth() ? 'm.Y' : 'd.m.Y');
            $this->byMonth() ? $cursor->addMonthNoOverflow() : $cursor->addDay();
        }

        return $buckets;
    }

    private static function day(string $date): Carbon
    {
        return Carbon::parse($date, self::TIMEZONE)->startOfDay();
    }
}
