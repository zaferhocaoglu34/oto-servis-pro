<?php

namespace App\Modules\Panel\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Models\Subscription;
use App\Modules\Tenancy\Http\Middleware\IdentifyTenant;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * İşletme paneli genel bakış. Bu aşamada karşılama ve abonelik/deneme bilgisi; gösterge
 * kartları Aşama 10'da eklenir.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $tenant = IdentifyTenant::tenant($request);

        $subscription = Subscription::query()->with('plan')
            ->where('tenant_id', $tenant->id)->orderByDesc('id')->first();

        return view('panel.dashboard', ['subscription' => $subscription]);
    }
}
