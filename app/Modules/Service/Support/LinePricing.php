<?php

namespace App\Modules\Service\Support;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Support\Decimal;

/**
 * Servis satırının tutar hesabı (yalnız sunucuda, satır satır, kuruşa yuvarlanarak).
 *
 * İndirim her zaman KDV dahil brütten düşülür, KDV sonra ayrılır:
 * brüt (KDV dahil) → − indirim → ödenecek → net = ödenecek / (1 + oran), KDV = ödenecek − net.
 */
final class LinePricing
{
    /**
     * İndirim oranı sıfırdan büyükse indirim orandan hesaplanır, değilse verilen tutar kullanılır.
     *
     * @return array{gross: string, discount: string, net: string, vat: string, total: string}
     */
    public static function calculate(string $quantity, string $unitPrice, bool $includesVat, string $vatRate, string $discountRate, string $discountAmount): array
    {
        $gross = self::gross($quantity, $unitPrice, $includesVat, $vatRate);
        $discount = Decimal::cmp($discountRate, '0') > 0 ? self::percent($gross, $discountRate) : Decimal::round($discountAmount, 2);

        if (Decimal::cmp($discount, $gross) > 0) {
            throw new BusinessRuleViolation('İndirim satır tutarından büyük olamaz.', 'discount_value');
        }

        $total = Decimal::sub($gross, $discount, 2);
        $net = Decimal::div(Decimal::mul($total, '100', 10), Decimal::add('100', $vatRate, 10), 2);

        return ['gross' => $gross, 'discount' => $discount, 'net' => $net, 'vat' => Decimal::sub($total, $net, 2), 'total' => $total];
    }

    /** KDV dahil brüt tutar. */
    public static function gross(string $quantity, string $unitPrice, bool $includesVat, string $vatRate): string
    {
        $amount = Decimal::mul($quantity, $unitPrice, 10);

        return $includesVat
            ? Decimal::round($amount, 2)
            : Decimal::div(Decimal::mul($amount, Decimal::add('100', $vatRate, 10), 10), '100', 2);
    }

    public static function percent(string $amount, string $rate): string
    {
        return Decimal::div(Decimal::mul($amount, $rate, 10), '100', 2);
    }

    /**
     * Genel indirimi satırlara KDV dahil tutarları oranında dağıtır. Paylar aşağı yuvarlanır, artan kuruş
     * en büyük satıra yazılır; hiçbir satırın payı kendi tutarını geçmez.
     *
     * @param  array<int, string>  $totals  satır id => ödenecek tutar
     * @return array<int, string>
     */
    public static function distribute(string $discount, array $totals): array
    {
        $sum = array_reduce($totals, fn (string $carry, string $total) => Decimal::add($carry, $total, 2), '0');

        if (Decimal::cmp($discount, $sum) > 0) {
            throw new BusinessRuleViolation('Genel indirim servis toplamından büyük olamaz.', 'general_discount');
        }

        $shares = [];
        $left = $discount;

        foreach ($totals as $id => $total) {
            $shares[$id] = Decimal::isZero($sum) ? '0.00' : bcdiv(bcmul($discount, $total, 4), $sum, 2);
            $left = Decimal::sub($left, $shares[$id], 2);
        }

        $order = array_keys($totals);
        usort($order, fn (int $a, int $b) => [Decimal::cmp($totals[$b], $totals[$a]), $a] <=> [0, $b]);

        foreach ($order as $id) {
            if (Decimal::isZero($left)) {
                break;
            }

            $room = Decimal::sub($totals[$id], $shares[$id], 2);
            $extra = Decimal::cmp($left, $room) > 0 ? $room : $left;
            $shares[$id] = Decimal::add($shares[$id], $extra, 2);
            $left = Decimal::sub($left, $extra, 2);
        }

        return $shares;
    }
}
