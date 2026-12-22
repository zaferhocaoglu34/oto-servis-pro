<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Models\NumberSequence;

/**
 * İşletmenin numara biçimleri ayarına (numara.bicimleri) göre belge numarası üretir: M-000001,
 * S2026-000123. Sayaç satır kilidiyle ilerler; aynı anda açılan kayıtlarda numara çakışmaz.
 */
class DocumentNumbers
{
    public const SETTING = 'numara.bicimleri';

    /** @var array<string, array{prefix: string, pad: int, yearly: bool}> */
    private const DEFAULTS = [
        'customer' => ['prefix' => 'M-', 'pad' => 6, 'yearly' => false],
        'current_account' => ['prefix' => 'C-', 'pad' => 6, 'yearly' => false],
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
            NumberSequence::query()->insertOrIgnore([
                'key' => $key, 'period' => $this->period($this->format($key)),
                'last_value' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function next(string $key): string
    {
        $format = $this->format($key);
        $year = now()->format('Y');
        $period = $this->period($format);
        $prefix = str_replace('{yil}', $year, (string) ($format['prefix'] ?? ''));

        return $this->sequences->formatted($key, $prefix, (int) ($format['pad'] ?? 6), $period);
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
        return ($format['yearly'] ?? false) ? now()->format('Y') : '';
    }
}
