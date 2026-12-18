<?php

namespace App\Modules\Panel\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Panel\Support\PanelAccess;
use App\Modules\Panel\Support\PanelSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Üst çubuktaki şube seçici. Personel yalnızca atandığı şubeyi seçebilir; sahip ve yönetici tümünü.
 */
class BranchSwitchController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        /** @var Employee $employee */
        $employee = $request->attributes->get('employee');
        $id = (int) $request->validate(['branch_id' => ['required', 'integer']])['branch_id'];

        $allowed = PanelAccess::seesAllBranches($employee)
            ? Branch::query()->where('is_active', true)->whereKey($id)->exists()
            : $employee->branches()->where('is_active', true)->whereKey($id)->exists();

        abort_unless($allowed, 403, 'Bu şubeye erişim yetkiniz yok.');

        $request->session()->put(PanelSession::BRANCH_KEY, $id);

        return back();
    }
}
