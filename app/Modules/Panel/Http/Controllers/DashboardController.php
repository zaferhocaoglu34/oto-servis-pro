<?php

namespace App\Modules\Panel\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Inventory\Support\ProductSearch;
use App\Modules\Panel\Http\Middleware\RequirePermission;
use App\Modules\Platform\Models\Subscription;
use App\Modules\Tenancy\Http\Middleware\IdentifyTenant;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * İşletme paneli genel bakış: karşılama, abonelik/deneme bilgisi ve stok yetkisi olana kritik stok
 * sayısı (Aşama 7). Diğer gösterge kartları raporlama aşamasında eklenir.
 */
class DashboardController extends Controller
{
    public function __construct(private readonly TenantSettings $settings) {}

    public function __invoke(Request $request): View
    {
        $tenant = IdentifyTenant::tenant($request);

        $subscription = Subscription::query()->with('plan')
            ->where('tenant_id', $tenant->id)->orderByDesc('id')->first();

        $employee = $request->attributes->get('employee');
        $seesStock = $employee instanceof Employee && RequirePermission::allows($employee, ['stok.goruntule']);

        return view('panel.dashboard', [
            'subscription' => $subscription,
            'criticalCount' => $seesStock ? ProductSearch::critical()->count() : null,
            // Gece mutabakatı fark bulduysa ayar yetkilisine gösterilir (Aşama 8).
            'reconciliation' => $employee instanceof Employee && RequirePermission::allows($employee, ['ayar.yonet']) ? $this->settings->get(TenantSettings::RECONCILIATION) : null,
            'negativeCount' => $seesStock ? ProductSearch::negativeCount() : null,
        ]);
    }
}
