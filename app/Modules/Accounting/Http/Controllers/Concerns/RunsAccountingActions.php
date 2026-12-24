<?php

namespace App\Modules\Accounting\Http\Controllers\Concerns;

use App\Modules\Accounting\Enums\CurrentAccountType;
use App\Modules\Accounting\Models\CashAccount;
use App\Modules\Accounting\Models\CurrentAccount;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Panel\Http\Middleware\RequirePermission;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

trait RunsAccountingActions
{
    /** @param  callable(): mixed  $action */
    private function run(callable $action, string $message, ?callable $redirect = null): RedirectResponse
    {
        try {
            $result = $action();
        } catch (BusinessRuleViolation $e) {
            return back()->withInput()->withErrors([$e->field => $e->getMessage()]);
        }

        return ($redirect !== null ? $redirect($result) : back())->with('status', $message);
    }

    private function actor(Request $request): Employee
    {
        /** @var Employee */
        return $request->attributes->get('employee');
    }

    private function can(Request $request, string $permission): bool
    {
        return RequirePermission::allows($this->actor($request), [$permission]);
    }

    /** Tedarikçi carisi alış tutarlarını gösterdiği için ayrıca maliyet.goruntule ister. */
    private function assertMaySee(Request $request, CurrentAccount $account): void
    {
        abort_if($account->account_type === CurrentAccountType::Supplier && ! $this->can($request, 'maliyet.goruntule'), 403, 'Bu işlem için yetkiniz yok.');
    }

    /** @return Collection<int, CashAccount> Personelin para alıp verebileceği etkin hesaplar */
    private function usableCashAccounts(Request $request): Collection
    {
        return CashAccount::query()->with('branch')->where('is_active', true)->visibleTo($this->actor($request))->inMenuOrder()->get();
    }
}
