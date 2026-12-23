<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Http\Controllers\Concerns\RunsStockActions;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Support\ProductSearch;
use App\Modules\Inventory\Support\TransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Depolar arası transfer (stok.yonet). */
class TransferController extends Controller
{
    use RunsStockActions;

    public function __construct(private readonly TransferService $transfers) {}

    public function index(): View
    {
        return view('panel.stock.transfers.index', [
            'transfers' => StockTransfer::query()->with(['fromWarehouse', 'toWarehouse', 'creator'])->withCount('items')->orderByDesc('id')->paginate(30),
        ]);
    }

    public function create(): View
    {
        return view('panel.stock.transfers.form', [
            'warehouses' => Warehouse::query()->with('branch')->where('is_active', true)->orderBy('name')->get(),
            'products' => Product::query()->where('is_active', true)->where('is_stock_tracked', true)->orderBy('name')->get(['id', 'sku', 'name', 'barcode']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'from_warehouse_id' => ['required', 'integer'],
            'to_warehouse_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.product_code' => ['nullable', 'string', 'max:300'],
            'items.*.quantity' => ['nullable', 'string', 'max:20'],
        ], [], ['from_warehouse_id' => 'kaynak depo', 'to_warehouse_id' => 'hedef depo']);

        $items = array_values(array_filter($data['items'], fn ($i) => ! empty($i['product_id']) || trim((string) ($i['product_code'] ?? '')) !== '' || trim((string) ($i['quantity'] ?? '')) !== ''));
        $items = array_map(fn ($i) => [
            'product_id' => ! empty($i['product_id']) ? (int) $i['product_id'] : (ProductSearch::resolveCode($i['product_code'] ?? null) ?? 0),
            'quantity' => (string) ($i['quantity'] ?? ''),
        ], $items);

        return $this->run(
            fn () => $this->transfers->create((int) $data['from_warehouse_id'], (int) $data['to_warehouse_id'], $items, $data['note'] ?? null, $this->actor($request)),
            'Transfer kaydedildi.',
            fn (StockTransfer $transfer) => redirect()->route('panel.stock.transfers.show', $transfer),
        );
    }

    public function show(StockTransfer $transfer): View
    {
        $transfer->load(['fromWarehouse.branch', 'toWarehouse.branch', 'creator', 'items.product.unit']);

        return view('panel.stock.transfers.show', ['transfer' => $transfer]);
    }
}
