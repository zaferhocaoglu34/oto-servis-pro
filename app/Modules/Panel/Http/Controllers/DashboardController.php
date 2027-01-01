<?php

namespace App\Modules\Panel\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Inventory\Support\ProductSearch;
use App\Modules\Panel\Http\Middleware\RequirePermission;
use App\Modules\Platform\Models\Subscription;
use App\Modules\Reporting\Support\DashboardSummary;
use App\Modules\Tenancy\Http\Middleware\IdentifyTenant;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * İşletme paneli genel bakış: karşılama, günün servis ve randevu sayıları, ciro, tahsilat ve alacak (Aşama 10),
 * kritik stok (Aşama 7) ve abonelik/deneme bilgisi. Her kart kendi iznini ister.
 */
class DashboardController extends Controller
{
    public function __construct(private readonly TenantSettings $settings, private readonly DashboardSummary $summary) {}

    public function __invoke(Request $request): View
    {
        $tenant = IdentifyTenant::tenant($request);

        $subscription = Subscription::query()->with('plan')
            ->where('tenant_id', $tenant->id)->orderByDesc('id')->first();

        $employee = $request->attributes->get('employee');
        $seesStock = $employee instanceof Employee && RequirePermission::allows($employee, ['stok.goruntule']);

        $branch = $request->attributes->get('branch');

        return view('panel.dashboard', [
            'summary' => $employee instanceof Employee ? $this->summary->for($employee, $branch instanceof Branch ? $branch : null) : null,
            'subscription' => $subscription,
            'criticalCount' => $seesStock ? ProductSearch::critical()->count() : null,
            // Gece mutabakatı fark bulduysa ayar yetkilisine gösterilir (Aşama 8).
            'reconciliation' => $employee instanceof Employee && RequirePermission::allows($employee, ['ayar.yonet']) ? $this->settings->get(TenantSettings::RECONCILIATION) : null,
            'negativeCount' => $seesStock ? ProductSearch::negativeCount() : null,
        ]);
    }
}
