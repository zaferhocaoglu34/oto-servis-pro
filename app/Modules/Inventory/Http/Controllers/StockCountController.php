<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Http\Controllers\Concerns\RunsStockActions;
use App\Modules\Inventory\Models\ProductStock;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Support\StockCountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Depo sayımları (stok.sayim). */
class StockCountController extends Controller
{
    use RunsStockActions;

    public function __construct(private readonly StockCountService $counts) {}

    public function index(): View
    {
        return view('panel.stock.counts.index', [
            'counts' => StockCount::query()->with(['warehouse', 'completer'])->withCount('items')->orderByDesc('id')->paginate(30),
            'warehouses' => Warehouse::query()->with('branch')->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:2000'],
        ], [], ['warehouse_id' => 'depo']);

        $warehouse = Warehouse::query()->find((int) $data['warehouse_id']);

        if ($warehouse === null) {
            return back()->withErrors(['warehouse_id' => 'Depo seçin.']);
        }

        return $this->run(
            fn () => $this->counts->start($warehouse, $data['note'] ?? null, $this->actor($request)),
            'Sayım başladı. Sayılan miktarları girip kaydedin; bitince tamamlayın.',
            fn (StockCount $count) => redirect()->route('panel.stock.counts.show', $count),
        );
    }

    public function show(Request $request, StockCount $count): View
    {
        $count->load(['warehouse.branch', 'completer', 'items.product.unit']);
        $current = ProductStock::query()->where('warehouse_id', $count->warehouse_id)->pluck('quantity', 'product_id');

        return view('panel.stock.counts.show', [
            'count' => $count,
            'items' => $count->items->sortBy(fn ($i) => $i->product?->name)->values(),
            'current' => $current,
        ]);
    }

    public function update(Request $request, StockCount $count): RedirectResponse
    {
        $data = $request->validate(['counted' => ['array', 'max:5000'], 'counted.*' => ['nullable', 'string', 'max:20']]);

        return $this->run(fn () => $this->counts->saveCounts($count, $data['counted'] ?? [], $this->actor($request)), 'Sayım kaydedildi.');
    }

    public function complete(Request $request, StockCount $count): RedirectResponse
    {
        return $this->run(fn () => $this->counts->complete($count, $this->actor($request)), 'Sayım tamamlandı; farklar stoka işlendi.');
    }

    public function cancel(Request $request, StockCount $count): RedirectResponse
    {
        return $this->run(fn () => $this->counts->cancel($count, $this->actor($request)), 'Sayım iptal edildi.');
    }
}
