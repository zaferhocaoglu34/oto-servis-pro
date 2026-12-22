<?php

namespace Tests\Unit\Vehicle;

use App\Modules\Vehicle\Support\PlateNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PlateNumberTest extends TestCase
{
    public function test_plates_are_normalized(): void
    {
        $this->assertSame('34ABC123', PlateNumber::normalize(' 34 abc 123 '));
        $this->assertSame('34ABC123', PlateNumber::normalize('34-ABC-123'));
        $this->assertSame('06IK1234', PlateNumber::normalize('06 ık 1234'));
        $this->assertSame('06IK1234', PlateNumber::normalize('06 İk 1234'));
        $this->assertSame('34 ABC 123', PlateNumber::format('34ABC123'));
    }

    /** @return array<string, array{string, bool}> */
    public static function plates(): array
    {
        return [
            '1 harf 4 rakam' => ['34A1234', true],
            '1 harf 5 rakam' => ['06A12345', true],
            '2 harf 3 rakam' => ['35AB123', true],
            '2 harf 4 rakam' => ['35AB1234', true],
            '3 harf 2 rakam' => ['34ABC12', true],
            '3 harf 3 rakam' => ['34ABC123', true],
            'il kodu 00' => ['00ABC123', false],
            'il kodu 82' => ['82ABC123', false],
            '3 harf 4 rakam' => ['34ABC1234', false],
            '1 harf 3 rakam' => ['34A123', false],
            'yabancı' => ['BAB1234', false],
        ];
    }

    #[DataProvider('plates')]
    public function test_turkish_plate_rule(string $plate, bool $valid): void
    {
        $this->assertSame($valid, PlateNumber::isTurkish($plate));
    }

    public function test_vin_rule(): void
    {
        $this->assertTrue(PlateNumber::isValidVin('WVWZZZ1JZXW000001'));
        $this->assertFalse(PlateNumber::isValidVin('WVWZZZ1JZXW00000I'));
        $this->assertFalse(PlateNumber::isValidVin('WVWZZZ1JZXW0000'));
        $this->assertSame('WVWZZZ1JZXW000001', PlateNumber::normalizeVin(' wvwzzz-1jzxw000001 '));
    }
}
