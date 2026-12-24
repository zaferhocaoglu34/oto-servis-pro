<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Enums\SettingType;
use App\Modules\Core\Models\Setting;

/**
 * İşletme ayarlarına okuma/yazma. Kayıt yoksa verilen varsayılan döner (eski işletmelerde
 * sonradan eklenen ayarlar için).
 */
class TenantSettings
{
    public const TECHNICIAN_LOGIN = 'personel.teknisyen_girisi';

    public const REQUIRE_TWO_FACTOR = 'guvenlik.iki_adimli_zorunlu';

    /** Stok eksiye düşebilir mi (Aşama 7, varsayılan kapalı). */
    public const NEGATIVE_STOCK_ALLOWED = 'stok.negatif_stok_izni';

    /** Servis kabulünde müşteri imzası zorunlu mu (Aşama 6, varsayılan kapalı). */
    public const SERVICE_SIGNATURE_REQUIRED = 'servis.imza_zorunlu';

    public function get(string $key, mixed $default = null): mixed
    {
        $setting = Setting::query()->where('key', $key)->first();

        return $setting === null ? $default : $setting->value;
    }

    public function bool(string $key, bool $default = false): bool
    {
        return (bool) $this->get($key, $default);
    }

    public function set(string $key, mixed $value, SettingType $type, ?int $employeeId): void
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'type' => $type, 'updated_by' => $employeeId]);
    }
}
