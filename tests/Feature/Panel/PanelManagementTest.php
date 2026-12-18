<?php

namespace Tests\Feature\Panel;

use App\Modules\Core\Enums\EmployeeStatus;
use App\Modules\Core\Mail\StaffInvitationMail;
use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Panel\Support\PanelSession;
use App\Modules\Platform\Enums\MembershipStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Models\UserTenantMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/**
 * Personel, rol, şube ve ayar ekranları: yetki kontrolü, paket limitleri ve işlem günlüğü.
 */
class PanelManagementTest extends TestCase
{
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    public function test_owner_invites_staff_who_accepts_and_logs_in_with_assigned_role(): void
    {
        $tenant = $this->provisionTenant('personeloto');
        $this->loginAsOwner($tenant);
        $branchId = $this->defaultBranchId($tenant);

        $this->get($this->panelUrl($tenant, 'yonetim/personel/yeni'))->assertOk()->assertSee('Servis danışmanı')->assertDontSee('value="isletme_sahibi"', false);

        $this->post($this->panelUrl($tenant, 'yonetim/personel'), [
            'first_name' => 'Mehmet',
            'last_name' => 'Kaya',
            'email' => 'mehmet@personeloto.example.test',
            'roles' => ['servis_danismani'],
            'branches' => [$branchId],
        ])->assertRedirect($this->panelUrl($tenant, 'yonetim/personel'))->assertSessionHasNoErrors();

        // Sahip rolü hiçbir zaman atanamaz.
        $this->post($this->panelUrl($tenant, 'yonetim/personel'), [
            'first_name' => 'Kötü',
            'last_name' => 'Niyet',
            'email' => 'kotu@personeloto.example.test',
            'roles' => ['isletme_sahibi'],
            'branches' => [$branchId],
        ])->assertSessionHasErrors('roles.0');

        $url = null;
        Mail::assertSent(StaffInvitationMail::class, function (StaffInvitationMail $mail) use (&$url): bool {
            $url = $mail->invitationUrl;

            return $mail->hasTo('mehmet@personeloto.example.test');
        });
        $this->assertStringStartsWith($this->panelUrl($tenant, 'davet/'), (string) $url);

        $membership = UserTenantMembership::query()->where('tenant_id', $tenant->id)->where('is_owner', false)->sole();
        $this->assertSame(MembershipStatus::Invited, $membership->status);
        $this->assertTrue($this->inTenant($tenant, fn () => ActivityLog::query()->where('event', 'staff.invited')->exists()));

        $this->post($this->panelUrl($tenant, 'cikis'));

        $this->post((string) $url, ['password' => self::STAFF_PASSWORD, 'password_confirmation' => self::STAFF_PASSWORD])->assertOk();
        $this->assertSame(MembershipStatus::Active, $membership->fresh()?->status);

        $this->panelLogin($tenant, 'mehmet@personeloto.example.test', self::STAFF_PASSWORD)->assertRedirect($this->panelUrl($tenant));
        $this->get($this->panelUrl($tenant))->assertOk()->assertSee('Mehmet');
        $this->get($this->panelUrl($tenant, 'yonetim/personel'))->assertForbidden();
        $this->get($this->panelUrl($tenant, 'yonetim/ayarlar'))->assertForbidden();
        $this->assertTrue($this->inTenant($tenant, fn () => ActivityLog::query()->where('event', 'auth.forbidden')->exists()));
    }

    public function test_user_limit_of_plan_blocks_extra_invitations(): void
    {
        $tenant = $this->provisionTenant('limitoto'); // Başlangıç paketi: 3 kullanıcı
        $this->loginAsOwner($tenant);
        $branchId = $this->defaultBranchId($tenant);

        foreach (['bir', 'iki'] as $name) {
            $this->post($this->panelUrl($tenant, 'yonetim/personel'), [
                'first_name' => ucfirst($name), 'last_name' => 'Personel', 'email' => "{$name}@limitoto.example.test",
                'roles' => ['teknisyen'], 'branches' => [$branchId],
            ])->assertSessionHasNoErrors();
        }

        $this->post($this->panelUrl($tenant, 'yonetim/personel'), [
            'first_name' => 'Üç', 'last_name' => 'Personel', 'email' => 'uc@limitoto.example.test',
            'roles' => ['teknisyen'], 'branches' => [$branchId],
        ])->assertSessionHasErrors('email');

        $this->assertSame(3, UserTenantMembership::query()->where('tenant_id', $tenant->id)->count());

        // Pasifleştirilen personel limitten düşer; yer açılır.
        $employee = $this->inTenant($tenant, fn () => Employee::query()->where('email', 'iki@limitoto.example.test')->sole());
        $this->post($this->panelUrl($tenant, "yonetim/personel/{$employee->id}/pasiflestir"))->assertSessionHasNoErrors();

        $this->post($this->panelUrl($tenant, 'yonetim/personel'), [
            'first_name' => 'Üç', 'last_name' => 'Personel', 'email' => 'uc@limitoto.example.test',
            'roles' => ['teknisyen'], 'branches' => [$branchId],
        ])->assertSessionHasNoErrors();
    }

    public function test_deactivated_staff_cannot_log_in_and_owner_cannot_be_deactivated(): void
    {
        $tenant = $this->provisionTenant('pasifoto');
        $staff = $this->addStaff($tenant, 'usta@pasifoto.example.test', ['teknisyen'], technician: true);
        $this->loginAsOwner($tenant);

        [$staffEmployee, $ownerEmployee] = $this->inTenant($tenant, fn () => [
            Employee::query()->where('user_id', $staff->id)->sole(),
            Employee::query()->where('user_id', $this->ownerOf($tenant)->id)->sole(),
        ]);

        $this->post($this->panelUrl($tenant, "yonetim/personel/{$ownerEmployee->id}/pasiflestir"))->assertSessionHasErrors();
        $this->post($this->panelUrl($tenant, "yonetim/personel/{$staffEmployee->id}/pasiflestir"))->assertSessionHasNoErrors();

        $fresh = $this->inTenant($tenant, fn () => Employee::query()->findOrFail($staffEmployee->id));
        $this->assertSame(EmployeeStatus::Passive, $fresh->status);
        $this->assertFalse($fresh->can_login);
        $this->assertSame(MembershipStatus::Disabled, UserTenantMembership::query()->where('user_id', $staff->id)->sole()->status);

        $this->post($this->panelUrl($tenant, 'cikis'));
        $this->panelLogin($tenant, $staff->email, self::STAFF_PASSWORD)->assertSessionHasErrors('email');
    }

    public function test_custom_roles_can_be_managed_but_system_roles_are_protected(): void
    {
        $tenant = $this->provisionTenant('roloto');
        $this->loginAsOwner($tenant);

        $this->post($this->panelUrl($tenant, 'yonetim/roller'), [
            'label' => 'Kasa Görevlisi',
            'permissions' => ['cari.goruntule', 'cari.tahsilat'],
        ])->assertRedirect($this->panelUrl($tenant, 'yonetim/roller'));

        $role = $this->inTenant($tenant, fn () => Role::query()->where('name', 'ozel_kasa_gorevlisi')->sole());
        $this->assertFalse((bool) $role->is_system);

        $this->put($this->panelUrl($tenant, "yonetim/roller/{$role->id}"), [
            'label' => 'Kasa Sorumlusu',
            'permissions' => ['cari.goruntule'],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['cari.goruntule'], $this->inTenant($tenant, fn () => $role->fresh()?->permissions()->pluck('name')->all()));

        // Bilinmeyen izin reddedilir.
        $this->put($this->panelUrl($tenant, "yonetim/roller/{$role->id}"), [
            'label' => 'Kasa Sorumlusu',
            'permissions' => ['her.sey'],
        ])->assertSessionHasErrors('permissions.0');

        // Personele atanmış rol silinemez.
        $user = $this->addStaff($tenant, 'kasa@roloto.example.test', [$role->name]);
        $this->delete($this->panelUrl($tenant, "yonetim/roller/{$role->id}"))->assertSessionHasErrors('role');

        $this->inTenant($tenant, fn () => Employee::query()->where('user_id', $user->id)->sole()->syncRoles(['muhasebe']));
        $this->delete($this->panelUrl($tenant, "yonetim/roller/{$role->id}"))->assertSessionHasNoErrors();
        $this->assertFalse($this->inTenant($tenant, fn () => Role::query()->whereKey($role->id)->exists()));

        $system = $this->inTenant($tenant, fn () => Role::query()->where('name', 'teknisyen')->sole());
        $this->put($this->panelUrl($tenant, "yonetim/roller/{$system->id}"), ['label' => 'Değişmesin', 'permissions' => []])->assertForbidden();
        $this->delete($this->panelUrl($tenant, "yonetim/roller/{$system->id}"))->assertForbidden();

        $events = $this->inTenant($tenant, fn () => ActivityLog::query()->where('event', 'like', 'role.%')->pluck('event')->all());
        $this->assertEqualsCanonicalizing(['role.created', 'role.updated', 'role.deleted'], $events);
    }

    public function test_branch_limit_and_default_branch_rules(): void
    {
        $tenant = $this->provisionTenant('subeoto'); // Başlangıç paketi: 1 şube
        $this->loginAsOwner($tenant);

        $this->post($this->panelUrl($tenant, 'yonetim/subeler'), ['code' => 'KADIKOY', 'name' => 'Kadıköy'])
            ->assertSessionHasErrors('name');

        $default = $this->inTenant($tenant, fn () => Branch::query()->where('is_default', true)->sole());
        $this->put($this->panelUrl($tenant, "yonetim/subeler/{$default->id}"), ['code' => $default->code, 'name' => $default->name])
            ->assertSessionHasErrors('is_active');

        $this->put($this->panelUrl($tenant, "yonetim/subeler/{$default->id}"), ['code' => $default->code, 'name' => 'Merkez Servis', 'is_active' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($this->inTenant($tenant, fn () => ActivityLog::query()->where('event', 'branch.updated')->exists()));
    }

    public function test_branch_switch_respects_branch_assignment(): void
    {
        $tenant = $this->provisionTenant('ikisube', 'profesyonel'); // 2 şube
        $this->loginAsOwner($tenant);

        $this->post($this->panelUrl($tenant, 'yonetim/subeler'), ['code' => 'SUBE-2', 'name' => 'İkinci Şube'])->assertSessionHasNoErrors();
        $second = $this->inTenant($tenant, fn () => Branch::query()->where('code', 'SUBE-2')->sole());

        // Sahip tüm şubeleri görür.
        $this->post($this->panelUrl($tenant, 'sube-sec'), ['branch_id' => $second->id])->assertRedirect();
        $this->assertSame($second->id, session(PanelSession::BRANCH_KEY));
        $this->post($this->panelUrl($tenant, 'cikis'));

        // Danışman yalnız atandığı şubeye geçebilir.
        $user = $this->addStaff($tenant, 'danisman@ikisube.example.test', ['servis_danismani']);
        $this->panelLogin($tenant, $user->email, self::STAFF_PASSWORD)->assertRedirect($this->panelUrl($tenant));
        $this->post($this->panelUrl($tenant, 'sube-sec'), ['branch_id' => $second->id])->assertForbidden();
        $this->post($this->panelUrl($tenant, 'sube-sec'), ['branch_id' => $this->defaultBranchId($tenant)])->assertRedirect();
    }

    public function test_settings_update_is_logged_and_takes_effect(): void
    {
        $tenant = $this->provisionTenant('ayaroto');
        $this->loginAsOwner($tenant);

        $this->get($this->panelUrl($tenant, 'yonetim/ayarlar'))->assertOk();
        $this->put($this->panelUrl($tenant, 'yonetim/ayarlar'), ['guvenlik_iki_adimli_zorunlu' => '1', 'personel_teknisyen_girisi' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertTrue($this->inTenant($tenant, fn () => app(TenantSettings::class)->bool(TenantSettings::REQUIRE_TWO_FACTOR)));
        $this->assertTrue($this->inTenant($tenant, fn () => ActivityLog::query()->where('event', 'settings.updated')->exists()));

        // Zorunlu iki adımlı doğrulama: sahibin henüz kurulumu yok, kurulum sayfasına yönlendirilir.
        $this->get($this->panelUrl($tenant))->assertRedirect($this->panelUrl($tenant, 'profil/iki-adimli'));
    }

    private function loginAsOwner(Tenant $tenant): void
    {
        $this->panelLogin($tenant, $this->ownerOf($tenant)->email, self::OWNER_PASSWORD)->assertRedirect($this->panelUrl($tenant));
    }

    private function defaultBranchId(Tenant $tenant): int
    {
        return (int) $this->inTenant($tenant, fn () => Branch::query()->where('is_default', true)->value('id'));
    }
}
