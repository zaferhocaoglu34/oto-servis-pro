<?php

namespace Database\Seeders\Tenant;

use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Yeni işletmenin başlangıç kayıtları: merkez şube, ana depo, merkez kasa, araç markaları
 * ve örnek işçilik kategorileri (fiyatsız). Tekrar çalıştırılabilir; işletmenin sonradan
 * yaptığı değişikliklerin üzerine yazmaz.
 */
class TenantStarterDataSeeder extends Seeder
{
    public const BRANCH_CODE = 'MRK';

    public const WAREHOUSE_CODE = 'D01';

    /** Türkiye'de yaygın araç markaları. İşletme listeye ekleme yapabilir. */
    public const VEHICLE_BRANDS = [
        'Alfa Romeo', 'Audi', 'BMW', 'BYD', 'Chery', 'Chevrolet', 'Citroën', 'Cupra', 'Dacia', 'DS',
        'Fiat', 'Ford', 'Honda', 'Hyundai', 'Isuzu', 'Iveco', 'Jaguar', 'Jeep', 'Kia', 'Land Rover',
        'Lexus', 'Mazda', 'Mercedes-Benz', 'MG', 'Mini', 'Mitsubishi', 'Nissan', 'Opel', 'Peugeot', 'Porsche',
        'Renault', 'Seat', 'Skoda', 'Smart', 'SsangYong', 'Subaru', 'Suzuki', 'Tesla', 'Togg', 'Toyota',
        'Volkswagen', 'Volvo',
    ];

    public const LABOR_CATEGORIES = ['Periyodik bakım', 'Mekanik', 'Elektrik', 'Lastik', 'Kaporta-boya'];

    public function run(TenantContext $context): void
    {
        $context->tenantOrFail();
        $db = DB::connection(TenantContext::CONNECTION);
        $now = now();

        $db->transaction(function () use ($db, $now): void {
            $db->table('branches')->insertOrIgnore([
                'code' => self::BRANCH_CODE, 'name' => 'Merkez', 'is_default' => true, 'is_active' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $branchId = $db->table('branches')->where('code', self::BRANCH_CODE)->value('id');

            $db->table('warehouses')->insertOrIgnore([
                'branch_id' => $branchId, 'code' => self::WAREHOUSE_CODE, 'name' => 'Ana depo', 'is_default' => true,
                'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);

            if (! $db->table('cash_accounts')->where('branch_id', $branchId)->exists()) {
                $db->table('cash_accounts')->insert([
                    'branch_id' => $branchId, 'account_type' => 'cash', 'name' => 'Merkez kasa',
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            $db->table('vehicle_brands')->insertOrIgnore(array_map(fn (string $name) => [
                'name' => $name, 'source' => 'platform', 'created_at' => $now, 'updated_at' => $now,
            ], self::VEHICLE_BRANDS));

            $db->table('labor_categories')->insertOrIgnore(array_map(fn (string $name, int $order) => [
                'name' => $name, 'sort_order' => $order, 'created_at' => $now, 'updated_at' => $now,
            ], self::LABOR_CATEGORIES, array_keys(self::LABOR_CATEGORIES)));
        });
    }
}
