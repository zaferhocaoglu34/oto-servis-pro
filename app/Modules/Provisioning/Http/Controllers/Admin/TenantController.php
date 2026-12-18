<?php

namespace App\Modules\Provisioning\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Enums\BillingCycle;
use App\Modules\Platform\Enums\BusinessType;
use App\Modules\Platform\Enums\MembershipStatus;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\PlatformAdmin;
use App\Modules\Platform\Models\SubscriptionPlan;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Provisioning\Exceptions\NoDatabaseServerAvailable;
use App\Modules\Provisioning\Http\Requests\StoreTenantRequest;
use App\Modules\Provisioning\TenantProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use LogicException;

/**
 * Süper admin: işletme listesi, elle işletme oluşturma ve kurulum adımlarının takibi.
 */
class TenantController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(TenantStatus::class)],
        ]);

        $tenants = Tenant::query()
            ->when($filters['q'] ?? null, function ($query, string $term): void {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(fn ($q) => $q->where('code', 'like', $like)
                    ->orWhere('subdomain', 'like', $like)
                    ->orWhere('display_name', 'like', $like)
                    ->orWhere('legal_name', 'like', $like)
                    ->orWhere('email', 'like', $like));
            })
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.tenants.index', [
            'tenants' => $tenants,
            'filters' => $filters,
            'statuses' => TenantStatus::cases(),
        ]);
    }

    public function create(): View
    {
        return view('admin.tenants.create', [
            'plans' => SubscriptionPlan::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'businessTypes' => BusinessType::cases(),
            'billingCycles' => BillingCycle::cases(),
            'domain' => config('platform.domain'),
        ]);
    }

    public function store(StoreTenantRequest $request, TenantProvisioner $provisioner): RedirectResponse
    {
        /** @var PlatformAdmin $admin */
        $admin = $request->user('admin');

        try {
            $tenant = $provisioner->start($request->toProvisioningRequest($admin), $admin);
        } catch (NoDatabaseServerAvailable $e) {
            return back()->withInput()->withErrors(['subdomain' => $e->getMessage()]);
        }

        return redirect()->route('admin.tenants.show', $tenant)
            ->with('status', "{$tenant->code} kodlu işletme oluşturuldu, kurulum başlatıldı.");
    }

    public function show(Tenant $tenant): View
    {
        $tenant->load([
            'provisioningSteps',
            'databaseConnection.server',
            'memberships' => fn ($q) => $q->where('is_owner', true)->with('user'),
            'subscriptions' => fn ($q) => $q->latest('id')->with('plan'),
            'createdByAdmin',
            'registrationRequest',
        ]);

        $owner = $tenant->memberships->first();

        return view('admin.tenants.show', [
            'tenant' => $tenant,
            'owner' => $owner,
            'subscription' => $tenant->subscriptions->first(),
            'canResume' => in_array($tenant->status, [TenantStatus::Pending, TenantStatus::Provisioning, TenantStatus::ProvisionFailed], true),
            'canResendInvitation' => $owner !== null && $owner->status === MembershipStatus::Invited && $tenant->status === TenantStatus::Active,
        ]);
    }

    public function resume(Request $request, Tenant $tenant, TenantProvisioner $provisioner): RedirectResponse
    {
        /** @var PlatformAdmin $admin */
        $admin = $request->user('admin');

        try {
            $provisioner->resume($tenant, $admin);
        } catch (LogicException $e) {
            return back()->withErrors(['tenant' => $e->getMessage()]);
        }

        return redirect()->route('admin.tenants.show', $tenant)->with('status', 'Kurulum kaldığı yerden yeniden başlatıldı.');
    }

    public function resendInvitation(Request $request, Tenant $tenant, TenantProvisioner $provisioner): RedirectResponse
    {
        /** @var PlatformAdmin $admin */
        $admin = $request->user('admin');

        try {
            $provisioner->resendInvitation($tenant, $admin);
        } catch (LogicException $e) {
            return back()->withErrors(['tenant' => $e->getMessage()]);
        }

        return redirect()->route('admin.tenants.show', $tenant)->with('status', 'Davet bağlantısı yeniden gönderildi.');
    }
}
