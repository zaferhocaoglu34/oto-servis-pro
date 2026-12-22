<?php

namespace Tests\Unit\Customer;

use App\Modules\Core\Support\Money;
use App\Modules\Customer\Support\NationalId;
use App\Modules\Customer\Support\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CustomerValueObjectsTest extends TestCase
{
    /** @return array<string, array{string, string|null}> */
    public static function phones(): array
    {
        return [
            'başında sıfır, boşluklu' => ['0532 123 45 67', '+905321234567'],
            'sıfırsız' => ['5321234567', '+905321234567'],
            '+90 ile' => ['+90 (532) 123-45-67', '+905321234567'],
            '0090 ile' => ['0090 532 123 45 67', '+905321234567'],
            'sabit hat' => ['0216 555 44 33', '+902165554433'],
            'yabancı' => ['+49 151 2345 6789', '+4915123456789'],
            'eksik hane' => ['0532 123 45', null],
            'geçersiz alan kodu' => ['0132 123 45 67', null],
            'harf' => ['0532 ABC 45 67', null],
            'boş' => ['', null],
        ];
    }

    #[DataProvider('phones')]
    public function test_phone_numbers_are_normalized_to_e164(string $input, ?string $expected): void
    {
        $this->assertSame($expected, PhoneNumber::normalize($input));
    }

    public function test_phone_display_format(): void
    {
        $this->assertSame('0532 123 45 67', PhoneNumber::format('+905321234567'));
        $this->assertSame('+4915123456789', PhoneNumber::format('+4915123456789'));
    }

    public function test_tckn_checksum_and_vkn(): void
    {
        $this->assertTrue(NationalId::isValidTckn('10000000146'));
        $this->assertFalse(NationalId::isValidTckn('10000000147'));
        $this->assertFalse(NationalId::isValidTckn('01234567890'));
        $this->assertFalse(NationalId::isValidTckn('1234567890'));
        $this->assertTrue(NationalId::isValidVkn('1234567890'));
        $this->assertFalse(NationalId::isValidVkn('123456789'));
        $this->assertSame('*******0146', NationalId::mask('10000000146'));
    }

    public function test_money_is_formatted_without_floats(): void
    {
        $this->assertSame('0,00 TL', Money::format('0.00'));
        $this->assertSame('12.345,60 TL', Money::format('12345.6'));
        $this->assertSame('-1.000.000,05 TL', Money::format('-1000000.05'));
        $this->assertSame('0,00 TL', Money::format('-0.00'));
        $this->assertSame('99,90', Money::format('99.90', false));
    }
}
