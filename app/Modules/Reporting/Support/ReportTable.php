<?php

namespace App\Modules\Reporting\Support;

/**
 * Rapor tablosu. Satır, sütun anahtarı => ham değer dizisidir; `url` anahtarı varsa ekranda ilk sütun bağlantı olur.
 * Toplam satırı bütün satırların toplamıdır, ekranda kısaltılan listede de değişmez.
 */
final readonly class ReportTable
{
    /**
     * @param  list<ReportColumn>  $columns
     * @param  list<array<string, string|null>>  $rows
     * @param  array<string, string|null>|null  $total
     * @param  string|null  $linkPermission  `url` bağlantılarının gösterileceği izin
     * @param  string|null  $chart  Sütun grafiği çizilecek değerin sütun anahtarı (yalnız ekranda)
     */
    public function __construct(
        public string $title,
        public array $columns,
        public array $rows,
        public ?array $total = null,
        public ?string $note = null,
        public ?string $chart = null,
        public string $empty = 'Bu seçimde kayıt yok.',
        public ?string $linkPermission = null,
    ) {}
}
