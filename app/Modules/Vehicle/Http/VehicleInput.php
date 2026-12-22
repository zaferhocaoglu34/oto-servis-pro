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
    /** @return array<string, mixed> */
    public static function validate(Request $request): array
    {
        $foreign = $request->boolean('foreign_plate');

        $data = $request->validate([
            'plate' => ['required', 'string', 'max:20', self::plateRule($foreign)],
            'foreign_plate' => ['nullable', 'boolean'],
            'brand_id' => ['nullable', 'integer', Rule::exists('tenant.vehicle_brands', 'id')],
            'model_name' => ['nullable', 'string', 'max:100', 'required_with:model_year'],
            'model_year' => ['nullable', 'integer', 'min:1950', 'max:'.(now()->year + 1)],
            'vin' => ['nullable', 'string', 'max:25', self::vinRule()],
            'engine_no' => ['nullable', 'string', 'max:30'],
            'fuel_type' => ['nullable', Rule::enum(FuelType::class)],
            'transmission' => ['nullable', Rule::enum(Transmission::class)],
            'color' => ['nullable', 'string', 'max:40'],
            'current_km' => ['nullable', 'integer', 'min:0', 'max:3000000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'model_name.required_with' => 'Model yılı girildiyse model de yazılmalıdır.',
        ], [
            'plate' => 'plaka', 'brand_id' => 'marka', 'model_name' => 'model', 'model_year' => 'model yılı',
            'vin' => 'şasi no', 'engine_no' => 'motor no', 'fuel_type' => 'yakıt', 'transmission' => 'vites',
            'color' => 'renk', 'current_km' => 'kilometre', 'notes' => 'not',
        ]);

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
