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

    /** Danışmanın yapabileceği en yüksek toplam indirim, yüzde (Aşama 8). */
    public const DISCOUNT_LIMIT = 'servis.indirim_siniri';

    public const DISCOUNT_LIMIT_DEFAULT = '10';

    /** Müşteri takip sayfası açık mı (Aşama 9, varsayılan açık). */
    public const TRACKING_ENABLED = 'takip.acik';

    /** Takip sayfasında tutarlar ve servis fişi görünür mü (Aşama 9, varsayılan açık). */
    public const TRACKING_SHOWS_AMOUNTS = 'takip.tutar_goster';

    /** Son gece mutabakatının sonucu (Aşama 8). */
    public const RECONCILIATION = 'mutabakat.son_sonuc';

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
