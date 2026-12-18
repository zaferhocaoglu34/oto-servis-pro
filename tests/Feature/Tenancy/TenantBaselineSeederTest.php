<?php

namespace Tests\Feature\Tenancy;

use App\Modules\Core\Models\Employee;
use App\Modules\Core\Models\Permission;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\PermissionCatalog;
use App\Modules\Tenancy\Exceptions\TenantContextMissing;
use App\Modules\Tenancy\TenantContext;
use Database\Seeders\Tenant\TenantBaselineSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Support\InteractsWithTenantDatabases;
use Tests\TestCase;

class TenantBaselineSeederTest extends TestCase
{
    use InteractsWithTenantDatabases;
    use RefreshDatabase;

    public function test_baseline_is_installed_and_can_be_rerun_without_duplicates_or_overwrites(): void
    {
        $tenant = $this->createTenantWithDatabase(migrate: true);
        $context = app(TenantContext::class);
        $context->initialize($tenant);

        $this->seed(TenantBaselineSeeder::class);

        $this->assertSame(count(PermissionCatalog::permissions()), Permission::query()->count());
        $this->assertSame(6, Role::query()->where('is_system', true)->count());
        $this->assertSame(count(TenantBaselineSeeder::UNITS), DB::connection('tenant')->table('units')->count());
        $this->assertSame(count(TenantBaselineSeeder::SETTINGS), Setting::query()->count());
        $this->assertSame(20, (int) Setting::query()->where('key', 'vergi.varsayilan_kdv_orani')->value('value'));

        // İşletme bir ayarı ve bir rolün izinlerini değiştirir; ikinci çalıştırma bunları ezmemeli.
        Setting::query()->where('key', 'stok.negatif_stok_izni')->update(['value' => json_encode(true)]);
        Role::findByName('depo', 'web')->givePermissionTo('rapor.finans');

        $this->seed(TenantBaselineSeeder::class);

        $this->assertSame(count(PermissionCatalog::permissions()), Permission::query()->count());
        $this->assertSame(6, Role::query()->count());
        $this->assertTrue(Setting::query()->where('key', 'stok.negatif_stok_izni')->value('value'));
        $this->assertTrue(Role::findByName('depo', 'web')->hasPermissionTo('rapor.finans'));
    }

    public function test_default_role_matrix_matches_the_approved_analysis(): void
    {
        $tenant = $this->createTenantWithDatabase(migrate: true);
        app(TenantContext::class)->initialize($tenant);
        $this->seed(TenantBaselineSeeder::class);

        $owner = Role::findByName(PermissionCatalog::OWNER_ROLE, 'web');
        $this->assertSame(count(PermissionCatalog::permissions()), $owner->permissions()->count());

        $manager = Role::findByName('isletme_yoneticisi', 'web');
        $this->assertTrue($manager->hasPermissionTo('servis.revize'));
        $this->assertFalse($manager->hasPermissionTo('abonelik.yonet'));
        $this->assertFalse($manager->hasPermissionTo('whatsapp.yonet'));

        $technician = Role::findByName('teknisyen', 'web');
        $this->assertTrue($technician->hasPermissionTo('servis.atanan'));
        $this->assertFalse($technician->hasPermissionTo('servis.kapat'));
        $this->assertFalse($technician->hasPermissionTo('cari.goruntule'));

        $this->assertFalse(Role::findByName('servis_danismani', 'web')->hasPermissionTo('servis.revize'));
        $this->assertTrue(Role::findByName('muhasebe', 'web')->hasPermissionTo('cari.odeme'));
        $this->assertTrue(Role::findByName('depo', 'web')->hasPermissionTo('stok.sayim'));
    }

    public function test_employee_roles_work_inside_the_tenant_database_and_system_roles_cannot_be_deleted(): void
    {
        $tenant = $this->createTenantWithDatabase(migrate: true);
        app(TenantContext::class)->initialize($tenant);
        $this->seed(TenantBaselineSeeder::class);

        $employee = Employee::query()->create(['first_name' => 'Mehmet', 'last_name' => 'Usta', 'is_technician' => true]);
        $employee->assignRole('teknisyen');

        $this->assertTrue($employee->fresh()->hasPermissionTo('servis.atanan'));
        $this->assertFalse($employee->fresh()->hasPermissionTo('servis.kapat'));

        $this->assertThrows(fn () => Role::findByName('teknisyen', 'web')->delete(), LogicException::class);

        // Başarısız silme girişimi rolün izinlerini ve atamalarını koparmamalı.
        $this->assertTrue(Role::findByName('teknisyen', 'web')->hasPermissionTo('servis.atanan'));
        $this->assertTrue($employee->fresh()->hasRole('teknisyen'));
    }

    public function test_seeder_refuses_to_run_without_tenant_context(): void
    {
        $this->expectException(TenantContextMissing::class);

        $this->seed(TenantBaselineSeeder::class);
    }
}
