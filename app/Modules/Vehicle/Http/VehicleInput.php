<?php

namespace App\Modules\Vehicle\Http;

use App\Modules\Vehicle\Enums\FuelType;
use App\Modules\Vehicle\Enums\Transmission;
use App\Modules\Vehicle\Support\PlateNumber;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Araç formu doğrulaması. Plaka ve şasi normalize edilir; Türk plakası kuralı "yabancı/özel plaka"
 * işaretlenmemişse denetlenir.
 */
final class VehicleInput
{
    /**
     * @param  string  $prefix  Servis kabul ekranındaki yeni araç alanları için önek (örn. "new_vehicle.").
     * @return array<string, mixed>
     */
    public static function validate(Request $request, string $prefix = ''): array
    {
        $p = fn (string $field): string => $prefix.$field;
        $foreign = $request->boolean($p('foreign_plate'));

        $data = $request->validate([
            $p('plate') => ['required', 'string', 'max:20', self::plateRule($foreign)],
            $p('foreign_plate') => ['nullable', 'boolean'],
            $p('brand_id') => ['nullable', 'integer', Rule::exists('tenant.vehicle_brands', 'id')],
            $p('model_name') => ['nullable', 'string', 'max:100', 'required_with:'.$p('model_year')],
            $p('model_year') => ['nullable', 'integer', 'min:1950', 'max:'.(now()->year + 1)],
            $p('vin') => ['nullable', 'string', 'max:25', self::vinRule()],
            $p('engine_no') => ['nullable', 'string', 'max:30'],
            $p('fuel_type') => ['nullable', Rule::enum(FuelType::class)],
            $p('transmission') => ['nullable', Rule::enum(Transmission::class)],
            $p('color') => ['nullable', 'string', 'max:40'],
            $p('current_km') => ['nullable', 'integer', 'min:0', 'max:3000000'],
            $p('notes') => ['nullable', 'string', 'max:2000'],
        ], [
            $p('model_name').'.required_with' => 'Model yılı girildiyse model de yazılmalıdır.',
        ], array_combine(
            array_map($p, ['plate', 'brand_id', 'model_name', 'model_year', 'vin', 'engine_no', 'fuel_type', 'transmission', 'color', 'current_km', 'notes']),
            ['plaka', 'marka', 'model', 'model yılı', 'şasi no', 'motor no', 'yakıt', 'vites', 'renk', 'kilometre', 'not'],
        ));

        $data = $prefix === '' ? $data : (array) data_get($data, rtrim($prefix, '.'), []);

        $data['plate'] = PlateNumber::normalize($data['plate']);
        $data['vin'] = isset($data['vin']) && $data['vin'] !== '' ? PlateNumber::normalizeVin($data['vin']) : null;

        if (($data['brand_id'] ?? null) === null) {
            $data['model_name'] = null;
        }

        return $data;
    }

    private static function plateRule(bool $foreign): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($foreign): void {
            $plate = PlateNumber::normalize((string) $value);

            if (strlen($plate) < 2 || strlen($plate) > 15) {
                $fail('Plaka 2 ile 15 karakter arasında olmalıdır.');
            } elseif (! $foreign && ! PlateNumber::isTurkish($plate)) {
                $fail('Plaka Türk plakası kuralına uymuyor (örn. 34 ABC 123). Yabancı veya özel plakaysa kutuyu işaretleyin.');
            }
        };
    }

    private static function vinRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! PlateNumber::isValidVin(PlateNumber::normalizeVin((string) $value))) {
                $fail('Şasi no 17 karakter olmalı; I, O ve Q harfleri kullanılmaz.');
            }
        };
    }
}
