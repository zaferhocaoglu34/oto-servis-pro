<?php

namespace App\Modules\Inventory\Http\Controllers\Concerns;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Panel\Http\Middleware\RequirePermission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

trait RunsStockActions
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

    /** Alış fiyatı ve ortalama maliyet yalnız maliyet.goruntule ile görünür (Aşama 7 kararı 8). */
    private function seesCost(Request $request): bool
    {
        return RequirePermission::allows($this->actor($request), ['maliyet.goruntule']);
    }
}
