<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Enums\EmployeeStatus;
use App\Modules\Core\Mail\StaffInvitationMail;
use App\Modules\Core\Models\Employee;
use App\Modules\Platform\Enums\MembershipStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Support\MembershipService;
use App\Modules\Provisioning\Support\OwnerInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use LogicException;

/**
 * Personel daveti, rol/şube ataması ve pasifleştirme.
 *
 * Üyelik master'da (MembershipService), personel kaydı işletme veritabanındadır; iki veritabanı
 * tek transaction'a giremediği için adımlar tekrar çalıştırılabilir yazılmıştır: aynı e-postayla
 * yeniden davet yarım kalan kaydı tamamlar.
 */
class StaffService
{
    public function __construct(
        private readonly MembershipService $memberships,
        private readonly OwnerInvitation $invitations,
        private readonly ActivityLogger $activity,
    ) {}

    /**
     * @param  array{first_name: string, last_name: string, email: string, phone?: string|null, title?: string|null, is_technician?: bool, roles: list<string>, branches: list<int>}  $data
     */
    public function invite(Tenant $tenant, array $data, Employee $inviter): Employee
    {
        $this->assertAssignableRoles($data['roles']);

        $name = trim($data['first_name'].' '.$data['last_name']);
        $membership = $this->memberships->invite($tenant, $data['email'], $name, $inviter->user_id);

        if ($membership->status === MembershipStatus::Active && Employee::query()->where('user_id', $membership->user_id)->exists()) {
            throw new LogicException('Bu kişi işletmede zaten aktif.');
        }

        $employee = DB::connection('tenant')->transaction(function () use ($membership, $data): Employee {
            $employee = Employee::withTrashed()->firstOrNew(['user_id' => $membership->user_id]);
            $employee->fill([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => mb_strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
                'title' => $data['title'] ?? null,
                'is_technician' => (bool) ($data['is_technician'] ?? false),
                'can_login' => true,
                'status' => EmployeeStatus::Active,
            ]);
            $employee->deleted_at = null;
            $employee->save();

            $employee->syncRoles($data['roles']);
            $this->syncBranches($employee, $data['branches']);

            return $employee;
        });

        if ($membership->status === MembershipStatus::Invited) {
            $this->sendInvitation($tenant, $employee, $inviter);
        }

        $this->activity->log('staff.invited', $employee, null, [
            'email' => $employee->email,
            'roles' => $data['roles'],
            'branches' => $data['branches'],
        ]);

        return $employee;
    }

    public function resendInvitation(Tenant $tenant, Employee $employee, Employee $inviter): void
    {
        $membership = $this->memberships->membership($tenant, (int) $employee->user_id);

        if ($membership === null || $membership->status !== MembershipStatus::Invited) {
            throw new LogicException('Bu personelin bekleyen daveti yok.');
        }

        $this->sendInvitation($tenant, $employee, $inviter);
        $this->activity->log('staff.invitation_resent', $employee);
    }

    /**
     * @param  array{phone?: string|null, title?: string|null, is_technician?: bool, can_login?: bool, roles: list<string>, branches: list<int>}  $data
     */
    public function update(Employee $employee, array $data, Employee $actor): void
    {
        $isOwner = $employee->hasRole(PermissionCatalog::OWNER_ROLE);

        if (! $isOwner) {
            $this->assertAssignableRoles($data['roles']);
        }

        if ($employee->is($actor) && array_key_exists('can_login', $data) && ! $data['can_login']) {
            throw new LogicException('Kendi giriş izninizi kapatamazsınız.');
        }

        $old = $this->snapshot($employee);

        DB::connection('tenant')->transaction(function () use ($employee, $data, $isOwner): void {
            $employee->fill([
                'phone' => $data['phone'] ?? null,
                'title' => $data['title'] ?? null,
                'is_technician' => (bool) ($data['is_technician'] ?? false),
            ]);

            if (! $isOwner) {
                $employee->can_login = (bool) ($data['can_login'] ?? $employee->can_login);
            }

            $employee->save();

            // Sahibin rolü değiştirilemez.
            if (! $isOwner) {
                $employee->syncRoles($data['roles']);
            }

            $this->syncBranches($employee, $data['branches']);
        });

        $this->activity->log('staff.updated', $employee, $old, $this->snapshot($employee->refresh()));
    }

    public function deactivate(Tenant $tenant, Employee $employee, Employee $actor): void
    {
        if ($employee->is($actor)) {
            throw new LogicException('Kendinizi pasifleştiremezsiniz.');
        }

        if ($employee->hasRole(PermissionCatalog::OWNER_ROLE)) {
            throw new LogicException('İşletme sahibi pasifleştirilemez.');
        }

        if ($employee->user_id !== null && $this->memberships->membership($tenant, (int) $employee->user_id) !== null) {
            $this->memberships->disable($tenant, (int) $employee->user_id);
        }

        $employee->forceFill(['status' => EmployeeStatus::Passive, 'can_login' => false, 'left_at' => now()->toDateString()])->save();

        $this->activity->log('staff.deactivated', $employee);
    }

    /** @param  list<string>  $roles */
    private function assertAssignableRoles(array $roles): void
    {
        if (in_array(PermissionCatalog::OWNER_ROLE, $roles, true)) {
            throw new LogicException('İşletme sahibi rolü atanamaz.');
        }
    }

    /** @param  list<int>  $branchIds */
    private function syncBranches(Employee $employee, array $branchIds): void
    {
        $branchIds = array_values(array_unique(array_map('intval', $branchIds)));
        $sync = [];

        foreach ($branchIds as $index => $id) {
            $sync[$id] = ['is_primary' => $index === 0];
        }

        $employee->branches()->sync($sync);
    }

    /** @return array<string, mixed> */
    private function snapshot(Employee $employee): array
    {
        return [
            'phone' => $employee->phone,
            'title' => $employee->title,
            'is_technician' => $employee->is_technician,
            'can_login' => $employee->can_login,
            'roles' => $employee->getRoleNames()->sort()->values()->all(),
            'branches' => $employee->branches()->pluck('branches.id')->sort()->values()->all(),
        ];
    }

    private function sendInvitation(Tenant $tenant, Employee $employee, Employee $inviter): void
    {
        $membership = $this->memberships->membership($tenant, (int) $employee->user_id) ?? throw new LogicException('Üyelik bulunamadı.');
        $token = $this->invitations->issue($membership);

        Mail::to((string) $employee->email)->send(new StaffInvitationMail(
            $tenant,
            $employee->fullName(),
            $inviter->fullName(),
            $this->invitations->url($tenant, $token),
            (int) config('platform.provisioning.invitation_ttl_hours', 48),
        ));
    }
}
