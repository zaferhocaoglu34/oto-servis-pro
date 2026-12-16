<?php

namespace Database\Seeders;

use App\Modules\Platform\Models\Feature;
use App\Modules\Platform\Models\PlanFeature;
use App\Modules\Platform\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

/**
 * Örnek paket iskeleti. Fiyatlar 0 ve paketler kayıt sayfasına kapalıdır (is_public = false):
 * gerçek fiyat ve limitler Aşama 11'de süper admin panelinden belirlenecek.
 */
class SubscriptionPlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            'baslangic' => ['Başlangıç', 1, ['users.max' => '3', 'branches.max' => '1', 'whatsapp.enabled' => 'false', 'whatsapp.monthly_quota' => '0', 'appointments.enabled' => 'true', 'reports.advanced' => 'false', 'api.enabled' => 'false', 'storage.max_mb' => '1024']],
            'profesyonel' => ['Profesyonel', 2, ['users.max' => '10', 'branches.max' => '2', 'whatsapp.enabled' => 'true', 'whatsapp.monthly_quota' => '1000', 'appointments.enabled' => 'true', 'reports.advanced' => 'true', 'api.enabled' => 'false', 'storage.max_mb' => '5120']],
            'kurumsal' => ['Kurumsal', 3, ['users.max' => 'unlimited', 'branches.max' => '10', 'whatsapp.enabled' => 'true', 'whatsapp.monthly_quota' => '5000', 'appointments.enabled' => 'true', 'reports.advanced' => 'true', 'api.enabled' => 'true', 'storage.max_mb' => '20480']],
        ];

        $featureIds = Feature::query()->pluck('id', 'key');

        foreach ($plans as $code => [$name, $order, $values]) {
            $plan = SubscriptionPlan::query()->firstOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'monthly_price' => 0,
                    'yearly_price' => 0,
                    'currency' => 'TRY',
                    'trial_days' => 14,
                    'is_public' => false,
                    'sort_order' => $order,
                    'is_active' => true,
                ],
            );

            foreach ($values as $key => $value) {
                PlanFeature::query()->firstOrCreate(
                    ['plan_id' => $plan->id, 'feature_id' => $featureIds[$key]],
                    ['value' => $value],
                );
            }
        }
    }
}
