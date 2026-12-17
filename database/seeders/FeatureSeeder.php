<?php

namespace Database\Seeders;

use App\Modules\Platform\Enums\FeatureType;
use App\Modules\Platform\Models\Feature;
use Illuminate\Database\Seeder;

/**
 * Paket özellik kataloğu. Anahtara göre ekler veya günceller; tekrar çalıştırmak güvenlidir.
 */
class FeatureSeeder extends Seeder
{
    public function run(): void
    {
        $features = [
            ['users.max', 'Kullanıcı sayısı', FeatureType::Limit, 'İşletmede aynı anda aktif olabilecek kullanıcı sayısı'],
            ['branches.max', 'Şube sayısı', FeatureType::Limit, 'Tanımlanabilecek şube sayısı'],
            ['whatsapp.enabled', 'WhatsApp bildirimleri', FeatureType::Boolean, 'WhatsApp Business Cloud API entegrasyonu'],
            ['whatsapp.monthly_quota', 'Aylık WhatsApp mesaj kotası', FeatureType::Limit, 'Ay içinde gönderilebilecek otomatik mesaj sayısı'],
            ['appointments.enabled', 'Randevu yönetimi', FeatureType::Boolean, null],
            ['reports.advanced', 'Gelişmiş raporlar', FeatureType::Boolean, 'Kar, teknisyen performansı ve yaşlandırma raporları'],
            ['api.enabled', 'API erişimi', FeatureType::Boolean, 'REST API anahtarı oluşturma'],
            ['storage.max_mb', 'Dosya depolama (MB)', FeatureType::Limit, 'Fotoğraf ve belgeler için alan'],
        ];

        foreach ($features as [$key, $name, $type, $description]) {
            Feature::query()->updateOrCreate(
                ['key' => $key],
                ['name' => $name, 'type' => $type, 'description' => $description],
            );
        }
    }
}
