<?php

namespace Database\Seeders\Tenant;

use App\Modules\Core\Enums\SettingType;
use App\Modules\Core\Models\Permission;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\PermissionCatalog;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Yeni işletme veritabanının başlangıç verileri: izinler, 6 varsayılan rol, ayarlar, birimler
 * ve numara sayaçları. Tekrar çalıştırılabilir (idempotent): var olan kayıtları çoğaltmaz,
 * işletmenin değiştirdiği ayar değerlerinin üzerine yazmaz.
 * İşletme bağlamı kurulmuşken çalıştırılır; kurulum otomasyonu (Aşama 3) tarafından çağrılır.
 */
class TenantBaselineSeeder extends Seeder
{
    /** @var array<string, array{value: mixed, type: SettingType}> */
    public const SETTINGS = [
        'vergi.varsayilan_kdv_orani' => ['value' => 20, 'type' => SettingType::Decimal],
        'stok.negatif_stok_izni' => ['value' => false, 'type' => SettingType::Boolean],
        'personel.teknisyen_girisi' => ['value' => false, 'type' => SettingType::Boolean],
        'guvenlik.iki_adimli_zorunlu' => ['value' => false, 'type' => SettingType::Boolean],
        'servis.imza_zorunlu' => ['value' => false, 'type' => SettingType::Boolean],
        'servis.indirim_siniri' => ['value' => 10, 'type' => SettingType::Decimal],
        'takip.acik' => ['value' => true, 'type' => SettingType::Boolean],
        'takip.tutar_goster' => ['value' => true, 'type' => SettingType::Boolean],
        'numara.bicimleri' => ['value' => [
            'customer' => ['prefix' => 'M-', 'pad' => 6, 'yearly' => false],
            'supplier' => ['prefix' => 'TD-', 'pad' => 5, 'yearly' => false],
            'current_account' => ['prefix' => 'C-', 'pad' => 6, 'yearly' => false],
            'service_order' => ['prefix' => 'S{yil}-', 'pad' => 6, 'yearly' => true],
            'payment' => ['prefix' => 'T{yil}-', 'pad' => 6, 'yearly' => true],
            'stock_count' => ['prefix' => 'SY{yil}-', 'pad' => 4, 'yearly' => true],
            'stock_transfer' => ['prefix' => 'TR{yil}-', 'pad' => 4, 'yearly' => true],
        ], 'type' => SettingType::Json],
    ];

    /** @var array<string, array{name: string, allows_decimal: bool}> */
    public const UNITS = [
        'ADET' => ['name' => 'Adet', 'allows_decimal' => false],
        'LT' => ['name' => 'Litre', 'allows_decimal' => true],
        'KG' => ['name' => 'Kilogram', 'allows_decimal' => true],
        'MT' => ['name' => 'Metre', 'allows_decimal' => true],
        'TKM' => ['name' => 'Takım', 'allows_decimal' => false],
    ];

    /** Yıllık olmayan sayaçlar; yıllık sayaçlar yılın ilk numarasında oluşur. */
    public const SEQUENCES = ['customer', 'supplier', 'current_account'];

    public function run(TenantContext $context): void
    {
        $context->tenantOrFail();

        DB::connection(TenantContext::CONNECTION)->transaction(function (): void {
            $this->seedPermissionsAndRoles();
            $this->seedSettings();
            $this->seedUnits();
            $this->seedSequences();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function seedPermissionsAndRoles(): void
    {
        foreach (PermissionCatalog::permissions() as $name => $meta) {
            Permission::query()->updateOrCreate(
                ['name' => $name, 'guard_name' => PermissionCatalog::GUARD],
                ['label' => $meta['label'], 'group' => $meta['group']],
            );
        }

        foreach (PermissionCatalog::roles() as $name => $meta) {
            $role = Role::query()->firstOrCreate(
                ['name' => $name, 'guard_name' => PermissionCatalog::GUARD],
                ['label' => $meta['label'], 'is_system' => true],
            );

            // Var olan rolün izinleri işletme tarafından değiştirilmiş olabilir; yalnızca ilk kurulumda atanır.
            // İşletme sahibi rolü her zaman tüm izinlere sahiptir.
            if ($role->wasRecentlyCreated || $name === PermissionCatalog::OWNER_ROLE) {
                $role->syncPermissions($meta['permissions']);
            }
        }
    }

    private function seedSettings(): void
    {
        foreach (self::SETTINGS as $key => $setting) {
            Setting::query()->firstOrCreate(
                ['key' => $key],
                ['value' => $setting['value'], 'type' => $setting['type']],
            );
        }
    }

    private function seedUnits(): void
    {
        $now = now();

        DB::connection(TenantContext::CONNECTION)->table('units')->insertOrIgnore(
            collect(self::UNITS)->map(fn (array $unit, string $code) => [
                'code' => $code,
                'name' => $unit['name'],
                'allows_decimal' => $unit['allows_decimal'],
                'created_at' => $now,
                'updated_at' => $now,
            ])->values()->all(),
        );
    }

    private function seedSequences(): void
    {
        $now = now();

        DB::connection(TenantContext::CONNECTION)->table('number_sequences')->insertOrIgnore(
            array_map(fn (string $key) => [
                'key' => $key,
                'period' => '',
                'last_value' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ], self::SEQUENCES),
        );
    }
}
