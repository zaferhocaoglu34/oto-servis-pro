<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Core\Support\Decimal;

/** Tek serili sütun grafiği. Yükseklikler en büyük değere göre yüzdedir; eksi değer sıfır çizilir, etiketi doğru kalır. */
final readonly class BarChart
{
    /** @param  list<array{label: string, value: string, height: string}>  $bars */
    private function __construct(public string $title, public array $bars) {}

    public static function fromTable(ReportTable $table): self
    {
        $column = array_values(array_filter($table->columns, fn (ReportColumn $c): bool => $c->key === $table->chart))[0];
        $name = $table->columns[0]->key;
        $points = [];

        foreach ($table->rows as $row) {
            $points[] = [(string) $row[$name], (string) $row[$column->key]];
        }

        return self::of($column->label, $points, $column->type);
    }

    /** @param  list<array{string, string}>  $points etiket, değer */
    public static function of(string $title, array $points, ValueType $type): self
    {
        $max = array_reduce($points, fn (string $m, array $p): string => Decimal::cmp($p[1], $m) > 0 ? $p[1] : $m, '0');

        return new self($title, array_map(fn (array $p): array => [
            'label' => $p[0],
            'value' => $type->format($p[1]),
            'height' => Decimal::isZero($max) || Decimal::isNegative($p[1]) ? '0' : Decimal::div(Decimal::mul($p[1], '100', 6), $max, 2),
        ], $points));
    }

    /** Az sütunda değer üstüne yazılır; çok sütunda yalnız üzerine gelince ve tabloda görünür. */
    public function showsValues(): bool
    {
        // 13: ay ortasından başlayan bir yıl 13 aya yayılır.
        return count($this->bars) <= 13;
    }
}
