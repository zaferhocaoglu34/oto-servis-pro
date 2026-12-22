<?php

namespace App\Modules\Customer\Http;

use App\Modules\Customer\Enums\CustomerType;
use App\Modules\Customer\Support\NationalId;
use App\Modules\Customer\Support\PhoneNumber;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Müşteri formu doğrulaması. Bireysel: ad, soyad, telefon zorunlu; kurumsal: ünvan ve telefon zorunlu.
 * TCKN ve VKN isteğe bağlıdır ama yazılmışsa geçerli olmalıdır. Telefon E.164'e çevrilir.
 */
final class CustomerInput
{
    /**
     * @param  string  $prefix  Araç formundaki hızlı müşteri alanları için önek (örn. "new_customer.").
     * @return array<string, mixed>
     */
    public static function validate(Request $request, string $prefix = ''): array
    {
        $p = fn (string $field): string => $prefix.$field;
        $type = $request->input($p('type'), CustomerType::Individual->value);
        $individual = $type === CustomerType::Individual->value;

        $data = $request->validate([
            $p('type') => ['required', Rule::enum(CustomerType::class)],
            $p('first_name') => [$individual ? 'required' : 'nullable', 'string', 'max:100'],
            $p('last_name') => [$individual ? 'required' : 'nullable', 'string', 'max:100'],
            $p('company_name') => [$individual ? 'nullable' : 'required', 'string', 'max:255'],
            $p('national_id') => ['nullable', 'string', self::tcknRule()],
            $p('tax_number') => ['nullable', 'string', self::vknRule()],
            $p('tax_office') => ['nullable', 'string', 'max:100'],
            $p('phone') => ['required', 'string', 'max:25', self::phoneRule()],
            $p('phone_secondary') => ['nullable', 'string', 'max:25', self::phoneRule()],
            $p('email') => ['nullable', 'email', 'max:191'],
            $p('address') => ['nullable', 'string', 'max:1000'],
            $p('city') => ['nullable', 'string', 'max:60'],
            $p('district') => ['nullable', 'string', 'max:60'],
            $p('notes') => ['nullable', 'string', 'max:2000'],
            $p('preferred_branch_id') => ['nullable', 'integer', Rule::exists('tenant.branches', 'id')->whereNull('deleted_at')],
            $p('notification_consent') => ['nullable', 'boolean'],
            $p('marketing_consent') => ['nullable', 'boolean'],
            $p('kvkk_consent') => ['nullable', 'boolean'],
        ], [], self::attributes($prefix));

        $data = $prefix === '' ? $data : (array) data_get($data, rtrim($prefix, '.'), []);

        $data['phone'] = PhoneNumber::normalize($data['phone'] ?? null);
        $data['phone_secondary'] = PhoneNumber::normalize($data['phone_secondary'] ?? null);
        $data['national_id'] = isset($data['national_id']) ? (preg_replace('/\D/', '', (string) $data['national_id']) ?: null) : null;
        $data['tax_number'] = isset($data['tax_number']) ? (preg_replace('/\D/', '', (string) $data['tax_number']) ?: null) : null;
        $data['notification_consent'] = $request->boolean($p('notification_consent'));
        $data['marketing_consent'] = $request->boolean($p('marketing_consent'));
        $data['kvkk_consent'] = $request->boolean($p('kvkk_consent'));

        return $data;
    }

    /** @return array<string, string> */
    public static function attributes(string $prefix = ''): array
    {
        $names = [
            'type' => 'müşteri tipi', 'first_name' => 'ad', 'last_name' => 'soyad', 'company_name' => 'ünvan',
            'national_id' => 'TC kimlik no', 'tax_number' => 'vergi no', 'tax_office' => 'vergi dairesi',
            'phone' => 'telefon', 'phone_secondary' => 'ikinci telefon', 'email' => 'e-posta', 'address' => 'adres',
            'city' => 'il', 'district' => 'ilçe', 'notes' => 'not', 'preferred_branch_id' => 'şube',
        ];

        return collect($names)->mapWithKeys(fn (string $label, string $key) => [$prefix.$key => $label])->all();
    }

    private static function phoneRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (PhoneNumber::normalize((string) $value) === null) {
                $fail('Telefon numarası geçersiz. Örnek: 0532 123 45 67 veya yabancı numara için +49 ...');
            }
        };
    }

    private static function tcknRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! NationalId::isValidTckn(preg_replace('/\D/', '', (string) $value) ?? '')) {
                $fail('TC kimlik numarası geçersiz.');
            }
        };
    }

    private static function vknRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! NationalId::isValidVkn(preg_replace('/\D/', '', (string) $value) ?? '')) {
                $fail('Vergi numarası 10 haneli olmalıdır.');
            }
        };
    }
}
