<?php

namespace App\Modules\Panel\Support;

use App\Modules\Core\Enums\EmployeeStatus;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\PermissionCatalog;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Platform\Enums\MembershipStatus;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Enums\UserStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Models\UserTenantMembership;

/**
 * Bir kullanıcının bu işletmenin paneline girip giremeyeceğine karar verir. Girişte ve oturum
 * açıkken her istekte çağrılır; böylece pasifleştirilen personelin oturumu hemen düşer.
 *
 * Koşulların hepsi gerekir: master hesap aktif, bu işletmede aktif üyelik, işletmedeki personel
 * kaydı aktif ve "girebilir", teknisyen girişi ayarı, işletme durumu (askı/iptalde yalnızca sahip).
 */
class PanelAccess
{
    public function __construct(private readonly TenantSettings $settings) {}

    /** Erişim yoksa kullanıcıya gösterilecek nedeni, varsa null döner. Tenant bağlamı kurulu olmalıdır. */
    public function denialReason(User $user, Tenant $tenant): ?string
    {
        if ($user->status !== UserStatus::Active || $user->trashed()) {
            return 'Hesabınız devre dışı.';
        }

        $membership = $this->membership($user, $tenant);

        if ($membership === null || $membership->status !== MembershipStatus::Active) {
            return 'Bu işletmede erişim yetkiniz yok.';
        }

        if (in_array($tenant->status, [TenantStatus::Suspended, TenantStatus::Cancelled], true) && ! $membership->is_owner) {
            return $tenant->status === TenantStatus::Suspended
                ? 'İşletme hesabı askıya alındı. Yalnızca işletme sahibi giriş yapabilir.'
                : 'İşletme hesabı iptal edildi. Yalnızca işletme sahibi giriş yapabilir.';
        }

        if (! in_array($tenant->status, [TenantStatus::Active, TenantStatus::Suspended, TenantStatus::Cancelled], true)) {
            return 'İşletme paneli şu anda kullanılamıyor.';
        }

        $employee = $this->employee($user);

        if ($employee === null || ! $employee->can_login || $employee->status !== EmployeeStatus::Active) {
            return 'Bu işletmede giriş izniniz yok.';
        }

        if ($this->isTechnicianOnly($employee) && ! $this->settings->bool(TenantSettings::TECHNICIAN_LOGIN)) {
            return 'Teknisyen girişi bu işletmede kapalı.';
        }

        return null;
    }

    public function membership(User $user, Tenant $tenant): ?UserTenantMembership
    {
        return UserTenantMembership::query()->where('tenant_id', $tenant->getKey())->where('user_id', $user->getKey())->first();
    }

    public function employee(User $user): ?Employee
    {
        return Employee::query()->where('user_id', $user->getKey())->first();
    }

    /** İşletme askıda/iptalse panel salt okunur çalışır. */
    public function isRestricted(Tenant $tenant): bool
    {
        return in_array($tenant->status, [TenantStatus::Suspended, TenantStatus::Cancelled], true);
    }

    private function isTechnicianOnly(Employee $employee): bool
    {
        $roles = $employee->getRoleNames()->all();

        return $roles === ['teknisyen'] || ($roles === [] && $employee->is_technician);
    }

    public static function seesAllBranches(Employee $employee): bool
    {
        return $employee->hasAnyRole([PermissionCatalog::OWNER_ROLE, 'isletme_yoneticisi']);
    }
}
