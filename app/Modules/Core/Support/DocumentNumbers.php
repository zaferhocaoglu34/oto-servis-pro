<?php

namespace App\Modules\Core\Support;

/**
 * İşletmenin numara biçimleri ayarına (numara.bicimleri) göre belge numarası üretir: M-000001,
 * S2026-000123. Sayaç satır kilidiyle ilerler; aynı anda açılan kayıtlarda numara çakışmaz.
 */
class DocumentNumbers
{
    public const SETTING = 'numara.bicimleri';

    /** Yıl işletmenin yerel saatine göre değişir; uygulama saati UTC'dir. */
    private const TIMEZONE = 'Europe/Istanbul';

    /** @var array<string, array{prefix: string, pad: int, yearly: bool}> */
    private const DEFAULTS = [
        'customer' => ['prefix' => 'M-', 'pad' => 6, 'yearly' => false],
        'current_account' => ['prefix' => 'C-', 'pad' => 6, 'yearly' => false],
        'service_order' => ['prefix' => 'S{yil}-', 'pad' => 6, 'yearly' => true],
        'payment' => ['prefix' => 'T{yil}-', 'pad' => 6, 'yearly' => true],
        'supplier' => ['prefix' => 'TD-', 'pad' => 5, 'yearly' => false],
        'stock_count' => ['prefix' => 'SY{yil}-', 'pad' => 4, 'yearly' => true],
        'stock_transfer' => ['prefix' => 'TR{yil}-', 'pad' => 4, 'yearly' => true],
    ];

    public function __construct(
        private readonly TenantSequenceGenerator $sequences,
        private readonly TenantSettings $settings,
    ) {}

    /**
     * Sayaç satırlarını iş transaction'ı açılmadan, kendi başına (autocommit) oluşturur.
     * Satır yoksa transaction içinde "insert or ignore" + "lock for update" eşzamanlı isteklerde
     * paylaşımlı kilidi özel kilide yükseltmeye çalışıp kilitlenmeye (deadlock) yol açar.
     */
    public function prepare(string ...$keys): void
    {
        foreach ($keys as $key) {
            $this->sequences->ensure($key, $this->period($this->format($key)));
        }
    }

    public function next(string $key): string
    {
        $format = $this->format($key);
        $year = (string) $this->year();
        $period = $this->period($format);
        $prefix = str_replace('{yil}', $year, (string) ($format['prefix'] ?? ''));

        return $this->sequences->formatted($key, $prefix, (int) ($format['pad'] ?? 6), $period);
    }

    /**
     * Aramada yalnız sıra numarası yazıldığında ("123") olası tam numaralar: yıllık sayaçlarda
     * bu yıl ve geçen yıl (S2026-000123, S2025-000123), yıllık olmayanlarda tek numara.
     *
     * @return list<string>
     */
    public function candidates(string $key, int $number): array
    {
        $format = $this->format($key);
        $pad = (int) ($format['pad'] ?? 6);
        $years = ($format['yearly'] ?? false) ? [$this->year(), $this->year() - 1] : [$this->year()];

        return array_values(array_unique(array_map(
            fn (int $year) => str_replace('{yil}', (string) $year, (string) ($format['prefix'] ?? '')).str_pad((string) $number, $pad, '0', STR_PAD_LEFT),
            $years,
        )));
    }

    /** @return array{prefix?: mixed, pad?: mixed, yearly?: mixed} */
    private function format(string $key): array
    {
        $formats = (array) $this->settings->get(self::SETTING, []);

        return is_array($formats[$key] ?? null) ? $formats[$key] : (self::DEFAULTS[$key] ?? ['prefix' => '', 'pad' => 6, 'yearly' => false]);
    }

    /** @param  array{prefix?: mixed, pad?: mixed, yearly?: mixed}  $format */
    private function period(array $format): string
    {
        return ($format['yearly'] ?? false) ? (string) $this->year() : '';
    }

    private function year(): int
    {
        return now(self::TIMEZONE)->year;
    }
}
