<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Core\Support\Decimal;

/**
 * Ödemelerin hangi borcu kapattığını yalnız rapor için hesaplar; cari deftere yazmaz. Servise bağlı tahsilat önce o
 * servisin borcunu kapatır, artanı ve bağlı olmayan ödemeler en eski borçtan düşülür.
 */
final class DebtAllocator
{
    /**
     * @template T of array{date: string, amount: string, key: int|null}
     *
     * @param  list<T>  $debts  date sıralama tarihi (Y-m-d), key belgenin kimliği
     * @param  array<int, string>  $linked  belge kimliği => ona bağlı ödeme
     * @param  string  $pool  bağlı olmayan ödemeler
     * @param  list<T>  $refunds  geri ödenen para: önce fazla ödemeden düşülür, karşılığı yoksa borç sayılır
     * @return list<T> kalan borçlar, tarih sırasıyla; amount kalan tutardır
     */
    public static function remaining(array $debts, array $linked, string $pool, array $refunds = []): array
    {
        foreach ($debts as $i => $debt) {
            if ($debt['key'] !== null && isset($linked[$debt['key']])) {
                [$debts[$i]['amount'], $linked[$debt['key']]] = self::settle($debt['amount'], $linked[$debt['key']]);
            }
        }

        foreach ($linked as $left) {
            $pool = Decimal::add($pool, $left, 2);
        }

        foreach ($refunds as $refund) {
            [$refund['amount'], $pool] = self::settle($refund['amount'], $pool);
            $debts[] = $refund;
        }

        usort($debts, fn (array $a, array $b): int => $a['date'] <=> $b['date']);

        foreach ($debts as $i => $debt) {
            [$debts[$i]['amount'], $pool] = self::settle($debts[$i]['amount'], $pool);
        }

        return array_values(array_filter($debts, fn (array $d): bool => ! Decimal::isZero($d['amount'])));
    }

    /** @return array{string, string} kalan borç, kalan ödeme */
    private static function settle(string $debt, string $payment): array
    {
        if (Decimal::cmp($payment, '0') <= 0) {
            return [$debt, $payment];
        }

        $used = Decimal::cmp($payment, $debt) < 0 ? $payment : $debt;

        return [Decimal::sub($debt, $used, 2), Decimal::sub($payment, $used, 2)];
    }
}
