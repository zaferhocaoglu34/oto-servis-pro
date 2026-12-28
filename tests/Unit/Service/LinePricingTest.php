<?php

namespace Tests\Unit\Service;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Service\Support\LinePricing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Satır tutarı, KDV ve indirim hesabı elle hesaplanmış değerlerle karşılaştırılır (Aşama 8 planı, hesap bölümü). */
class LinePricingTest extends TestCase
{
    /**
     * @param  list<string>  $input  miktar, birim fiyat, KDV dahil mi, KDV oranı, indirim oranı, indirim tutarı
     * @param  array<string, string>  $expected
     */
    #[DataProvider('amounts')]
    public function test_amounts_match_hand_computed_values(array $input, array $expected): void
    {
        [$quantity, $price, $includes, $vat, $rate, $amount] = $input;

        $this->assertSame($expected, LinePricing::calculate($quantity, $price, $includes === '1', $vat, $rate, $amount));
    }

    /** @return array<string, array{list<string>, array<string, string>}> */
    public static function amounts(): array
    {
        $r = fn (string $gross, string $discount, string $net, string $vat, string $total) => compact('gross', 'discount', 'net', 'vat', 'total');

        return [
            'KDV dahil, %10 indirim' => [['1', '1200.00', '1', '20', '10', '0'], $r('1200.00', '120.00', '900.00', '180.00', '1080.00')],
            'KDV hariç, ondalık miktar' => [['4.500', '320.00', '0', '20', '0', '0'], $r('1728.00', '0.00', '1440.00', '288.00', '1728.00')],
            'KDV hariç, kuruş yuvarlama' => [['1', '33.33', '0', '20', '0', '0'], $r('40.00', '0.00', '33.33', '6.67', '40.00')],
            'yarım kuruş yukarı yuvarlanır' => [['0.5', '0.01', '1', '0', '0', '0'], $r('0.01', '0.00', '0.01', '0.00', '0.01')],
            'KDV %10, tutar indirimi' => [['3', '99.90', '1', '10', '0', '19.70'], $r('299.70', '19.70', '254.55', '25.45', '280.00')],
            'KDV %1 hariç' => [['2.125', '17.40', '0', '1', '0', '0'], $r('37.34', '0.00', '36.97', '0.37', '37.34')],
            'KDV %0' => [['1', '500.00', '0', '0', '0', '50'], $r('500.00', '50.00', '450.00', '0.00', '450.00')],
            'fiyatsız satır' => [['3', '0', '1', '20', '10', '0'], $r('0.00', '0.00', '0.00', '0.00', '0.00')],
            'tam indirim' => [['1', '100', '1', '20', '100', '0'], $r('100.00', '100.00', '0.00', '0.00', '0.00')],
        ];
    }

    public function test_discount_larger_than_the_line_is_rejected(): void
    {
        $this->expectException(BusinessRuleViolation::class);
        LinePricing::calculate('1', '100', true, '20', '0', '100.01');
    }

    /**
     * @param  array<int, string>  $totals
     * @param  array<int, string>  $expected
     */
    #[DataProvider('distributions')]
    public function test_general_discount_is_distributed_proportionally(string $discount, array $totals, array $expected): void
    {
        $this->assertSame($expected, LinePricing::distribute($discount, $totals));
    }

    /** @return array<string, array{string, array<int, string>, array<int, string>}> */
    public static function distributions(): array
    {
        return [
            'plandaki örnek' => ['100.00', [7 => '1080.00', 9 => '1728.00'], [7 => '38.46', 9 => '61.54']],
            'artan kuruş en büyük satıra' => ['100.00', [1 => '100.00', 2 => '100.01', 3 => '100.00'], [1 => '33.33', 2 => '33.34', 3 => '33.33']],
            'eşit satırlarda artan kuruş ilk satıra' => ['0.05', [1 => '10.00', 2 => '10.00'], [1 => '0.03', 2 => '0.02']],
            'sıfır satır pay almaz' => ['10.00', [1 => '0.00', 2 => '50.00'], [1 => '0.00', 2 => '10.00']],
            'toplamın tamamı' => ['30.00', [1 => '10.01', 2 => '19.99'], [1 => '10.01', 2 => '19.99']],
        ];
    }

    public function test_discount_share_never_exceeds_the_line_total(): void
    {
        $totals = [];
        for ($i = 1; $i <= 40; $i++) {
            $totals[$i] = $i === 40 ? '0.02' : '0.01';
        }
        $shares = LinePricing::distribute('0.20', $totals);

        $this->assertSame('0.20', array_reduce($shares, fn (string $c, string $s) => bcadd($c, $s, 2), '0'));
        foreach ($shares as $id => $share) {
            $this->assertGreaterThanOrEqual(0, bccomp($share, '0', 2));
            $this->assertLessThanOrEqual(0, bccomp($share, $totals[$id], 2));
        }
    }
}
