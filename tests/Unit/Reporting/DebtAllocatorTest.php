<?php

namespace Tests\Unit\Reporting;

use App\Modules\Reporting\Support\DebtAllocator;
use PHPUnit\Framework\TestCase;

class DebtAllocatorTest extends TestCase
{
    public function test_linked_payment_closes_its_own_service_first_and_the_rest_goes_to_the_oldest_debt(): void
    {
        $debts = [$this->debt('2027-01-01', '100.00', 1), $this->debt('2027-02-01', '200.00', 2), $this->debt('2027-03-01', '300.00', 3)];

        // 3 numaralı servise 350 ödendi: kendi borcu kapanır, artan 50 en eskiye gider; bağlı olmayan 70 de oradan başlar.
        $this->assertSame([['2027-02-01', '180.00']], $this->left(DebtAllocator::remaining($debts, [3 => '350.00'], '70.00')));
        $this->assertSame([['2027-01-01', '100.00'], ['2027-02-01', '200.00'], ['2027-03-01', '300.00']], $this->left(DebtAllocator::remaining($debts, [], '0.00')));
        $this->assertSame([], DebtAllocator::remaining($debts, [1 => '100.00'], '500.00'));
    }

    public function test_payment_for_a_service_without_debt_counts_as_unlinked(): void
    {
        $this->assertSame([['2027-01-01', '60.00']], $this->left(DebtAllocator::remaining([$this->debt('2027-01-01', '100.00', 1)], [9 => '40.00'], '0.00')));
    }

    public function test_refund_uses_up_the_overpayment_and_becomes_a_debt_only_when_nothing_is_left(): void
    {
        $debts = [$this->debt('2027-01-01', '100.00', 1)];
        $refund = [$this->debt('2027-02-01', '300.00', null)];

        $this->assertSame([], DebtAllocator::remaining($debts, [], '400.00', $refund));
        $this->assertSame([['2027-01-01', '100.00'], ['2027-02-01', '300.00']], $this->left(DebtAllocator::remaining($debts, [], '0.00', $refund)));
    }

    /** @return array{date: string, amount: string, key: int|null} */
    private function debt(string $date, string $amount, ?int $key): array
    {
        return ['date' => $date, 'amount' => $amount, 'key' => $key];
    }

    /**
     * @param  list<array{date: string, amount: string, key: int|null}>  $debts
     * @return list<array{string, string}>
     */
    private function left(array $debts): array
    {
        return array_map(fn (array $d): array => [$d['date'], $d['amount']], $debts);
    }
}
