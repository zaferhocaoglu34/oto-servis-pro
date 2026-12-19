<?php

namespace Tests\Support;

use App\Modules\Core\Enums\EmployeeStatus;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Platform\Enums\MembershipStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Models\UserTenantMembership;
use App\Modules\Provisioning\Support\OwnerInvitation;
use App\Modules\Provisioning\TenantProvisioner;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

/**
 * İşletme paneli testleri: kurulum hattıyla gerçek işletme açar, sahibin parolasını belirler,
 * personel ekler ve panele giriş yapar. InteractsWithProvisioning ile birlikte kullanılır.
 */
trait InteractsWithPanel
{
    protected const OWNER_PASSWORD = 'Sahip-Parola-2026';

    protected const STAFF_PASSWORD = 'Personel-Parola-2026';

    protected function provisionTenant(string $subdomain, string $plan = 'baslangic'): Tenant
    {
        Mail::fake();

        if ($this->provisioningServer === null) {
            $this->addProvisioningServer();
        }

        $tenant = app(TenantProvisioner::class)->start($this->provisioningRequest(['subdomain' => $subdomain, 'planCode' => $plan]));
        $owner = $this->ownerOf($tenant);
        $membership = UserTenantMembership::query()->where('tenant_id', $tenant->id)->where('user_id', $owner->id)->sole();

        if ($membership->status === MembershipStatus::Invited) {
            app(OwnerInvitation::class)->accept($membership, self::OWNER_PASSWORD);
        }

        return $tenant->fresh();
    }

    protected function ownerOf(Tenant $tenant): User
    {
        return UserTenantMembership::query()->where('tenant_id', $tenant->id)->where('is_owner', true)->sole()->user()->firstOrFail();
    }

    /** @param  list<string>  $roles */
    protected function addStaff(Tenant $tenant, string $email, array $roles, bool $technician = false): User
    {
        $user = User::query()->where('email', $email)->first() ?? User::query()->create([
            'name' => 'Personel '.$email,
            'email' => $email,
            'password' => self::STAFF_PASSWORD,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        UserTenantMembership::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'user_id' => $user->id],
            ['is_owner' => false, 'status' => MembershipStatus::Active, 'accepted_at' => now()],
        );

        app(TenantContext::class)->run($tenant, function () use ($user, $email, $roles, $technician): void {
            $employee = Employee::query()->firstOrCreate(['user_id' => $user->id], [
                'first_name' => 'Personel',
                'last_name' => strtok($email, '@'),
                'email' => $email,
                'can_login' => true,
                'is_technician' => $technician,
                'status' => EmployeeStatus::Active,
            ]);
            $employee->syncRoles($roles);
            $employee->branches()->syncWithoutDetaching([Branch::query()->where('is_default', true)->value('id') => ['is_primary' => true]]);
        });

        return $user;
    }

    protected function panelUrl(Tenant $tenant, string $path = '/'): string
    {
        $base = 'http://'.$tenant->subdomain.'.'.config('platform.domain');

        // Laravel kök adresi sonda eğik çizgi olmadan üretir.
        return trim($path, '/') === '' ? $base : $base.'/'.ltrim($path, '/');
    }

    protected function panelLogin(Tenant $tenant, string $email, string $password, bool $remember = false): TestResponse
    {
        return $this->post($this->panelUrl($tenant, 'giris'), array_filter(['email' => $email, 'password' => $password, 'remember' => $remember ? '1' : null]));
    }

    protected function inTenant(Tenant $tenant, \Closure $callback): mixed
    {
        return app(TenantContext::class)->run($tenant, $callback);
    }
}
