<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Enums\MovementType;
use App\Modules\Inventory\Http\Controllers\Concerns\RunsStockActions;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Stok hareket defteri (salt okunur). */
class MovementController extends Controller
{
    use RunsStockActions;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'tur' => ['nullable', Rule::enum(MovementType::class)],
            'depo' => ['nullable', 'string', 'max:20'],
            'baslangic' => ['nullable', 'date'],
            'bitis' => ['nullable', 'date'],
        ]);

        $warehouse = ! empty($filters['depo']) ? Warehouse::query()->where('code', $filters['depo'])->first() : null;

        return view('panel.stock.movements.index', [
            'movements' => StockMovement::query()->with(['product.unit', 'warehouse', 'creator'])
                ->when(! empty($filters['tur']), fn ($q) => $q->where('movement_type', $filters['tur']))
                ->when($warehouse !== null, fn ($q) => $q->where('warehouse_id', $warehouse?->id))
                ->when(! empty($filters['baslangic']), fn ($q) => $q->where('created_at', '>=', $filters['baslangic'].' 00:00:00'))
                ->when(! empty($filters['bitis']), fn ($q) => $q->where('created_at', '<=', $filters['bitis'].' 23:59:59'))
                ->orderByDesc('id')->paginate(50)->withQueryString(),
            'filters' => $filters,
            'warehouses' => Warehouse::query()->orderBy('name')->get(),
            'seesCost' => $this->seesCost($request),
        ]);
    }
}
