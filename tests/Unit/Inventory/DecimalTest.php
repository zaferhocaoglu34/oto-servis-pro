<?php

namespace Tests\Unit\Inventory;

use App\Modules\Core\Support\Decimal;
use PHPUnit\Framework\TestCase;

/** Para ve miktar hesapları kayan nokta kullanmadan, bcmath ile yapılır. */
class DecimalTest extends TestCase
{
    public function test_rounding_is_half_away_from_zero_without_negative_zero(): void
    {
        $this->assertSame('2.35', Decimal::round('2.345', 2));
        $this->assertSame('-2.35', Decimal::round('-2.345', 2));
        $this->assertSame('0.00', Decimal::round('-0.0001', 2));
        $this->assertSame('0.30', Decimal::round(Decimal::add('0.1', '0.2', 10), 2));
    }

    public function test_division_and_multiplication_are_exact_to_scale(): void
    {
        $this->assertSame('3.3333', Decimal::div('10', '3', 4));
        $this->assertSame('55.56', Decimal::mul('4.500', '12.3456', 2));
        $this->expectException(\DivisionByZeroError::class);
        Decimal::div('1', '0');
    }

    public function test_parse_accepts_turkish_and_dot_decimals(): void
    {
        $this->assertSame('1250.5', Decimal::parse('1.250,5'));
        $this->assertSame('1250.5', Decimal::parse('1250.5'));
        $this->assertSame('12', Decimal::parse(' 12 '));
        $this->assertNull(Decimal::parse('12a'));
        $this->assertNull(Decimal::parse(''));
        $this->assertSame('1.234,5', Decimal::forDisplay('1234.500'));
        $this->assertSame('1234,5', Decimal::forInput('1234.500'));
        $this->assertSame('-3', Decimal::forDisplay('-3.000'));
    }
}
