<?php

namespace Database\Seeders;

use App\Modules\Platform\Models\SystemSetting;
use Illuminate\Database\Seeder;

/**
 * Onaylanan varsayılan platform ayarları (sistem analizi, Alınan kararlar).
 * Mevcut değerlerin üzerine yazmaz.
 */
class SystemSettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            'trial.default_days' => [14, 'Ücretsiz deneme süresi (gün)'],
            'billing.grace_days' => [7, 'Ödeme başarısız olduğunda tam erişimli ek süre (gün)'],
            'retention.after_cancel_days' => [90, 'İptal sonrası verinin saklanacağı süre (gün)'],
            'registration.enabled' => [false, 'Self-service kayıt açık mı (Aşama 3 tamamlanınca açılacak)'],
            'registration.request_ttl_hours' => [48, 'Doğrulanmayan kayıt talebinin geçerlilik süresi (saat)'],
        ];

        foreach ($settings as $key => [$value, $description]) {
            SystemSetting::query()->firstOrCreate(
                ['key' => $key],
                ['value' => $value, 'description' => $description, 'is_encrypted' => false],
            );
        }
    }
}
