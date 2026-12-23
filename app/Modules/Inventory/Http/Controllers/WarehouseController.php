<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Branch;
use App\Modules\Inventory\Http\Controllers\Concerns\RunsStockActions;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Support\WarehouseService;
use App\Modules\Panel\Http\Middleware\RequirePermission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Depolar: listeyi stok.goruntule görür, ekleme/düzenleme stok.yonet. */
class WarehouseController extends Controller
{
    use RunsStockActions;

    public function __construct(private readonly WarehouseService $warehouses) {}

    public function index(Request $request): View
    {
        return view('panel.stock.warehouses.index', [
            'warehouses' => Warehouse::query()->with('branch')->withCount(['stocks as product_count' => fn ($q) => $q->where('quantity', '!=', 0)])->orderBy('branch_id')->orderBy('name')->get(),
            'branches' => Branch::query()->orderBy('name')->get(),
            'canManage' => RequirePermission::allows($this->actor($request), ['stok.yonet']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('tenant.branches', 'id')],
            'code' => ['required', 'string', 'max:20', 'regex:/^[\pL\pN._-]+$/u'],
            'name' => ['required', 'string', 'max:100'],
            'is_default' => ['nullable', 'boolean'],
        ], ['code.regex' => 'Kod yalnız harf, rakam, nokta, tire ve alt çizgi içerebilir.'], ['branch_id' => 'şube', 'code' => 'kod', 'name' => 'ad']);

        return $this->run(fn () => $this->warehouses->create((int) $data['branch_id'], $data['code'], $data['name'], $request->boolean('is_default'), $this->actor($request)), 'Depo eklendi.');
    }

    public function update(Request $request, Warehouse $warehouse): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100']], [], ['name' => 'ad']);

        return $this->run(fn () => $this->warehouses->update($warehouse, $data['name'], $request->boolean('is_default'), $request->boolean('is_active'), $this->actor($request)), 'Depo güncellendi.');
    }
}
