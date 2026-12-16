<?php

namespace App\Modules\Platform\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Enums\SubscriptionStatus;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Enums\TicketStatus;
use App\Modules\Platform\Models\Subscription;
use App\Modules\Platform\Models\SupportTicket;
use App\Modules\Platform\Models\Tenant;
use Illuminate\View\View;

/**
 * Süper admin genel bakış ekranı. Aşama 1'de yalnızca temel sayılar; ayrıntılı ekranlar
 * ilgili aşamalarda eklenir.
 */
class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $tenantCounts = Tenant::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('admin.dashboard', [
            'activeTenants' => (int) ($tenantCounts[TenantStatus::Active->value] ?? 0),
            'provisionFailed' => (int) ($tenantCounts[TenantStatus::ProvisionFailed->value] ?? 0),
            'suspendedTenants' => (int) ($tenantCounts[TenantStatus::Suspended->value] ?? 0),
            'trialingSubscriptions' => Subscription::query()->where('status', SubscriptionStatus::Trialing)->count(),
            'openTickets' => SupportTicket::query()->whereIn('status', [TicketStatus::Open, TicketStatus::WaitingSupport])->count(),
        ]);
    }
}
