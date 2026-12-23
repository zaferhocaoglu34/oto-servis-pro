<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Branch;
use App\Modules\Inventory\Http\Controllers\Concerns\RunsStockActions;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Models\ProductStock;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Support\ProductSearch;
use App\Modules\Inventory\Support\ProductService;
use App\Modules\Inventory\Support\StockAdjustments;
use App\Modules\Panel\Http\Middleware\RequirePermission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Ürün listesi, kartı, kritik stok listesi ve elle düzeltme. */
class ProductController extends Controller
{
    use RunsStockActions;

    public function __construct(
        private readonly ProductService $products,
        private readonly StockAdjustments $adjustments,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'kategori' => ['nullable', 'integer'],
            'durum' => ['nullable', Rule::in(['etkin', 'pasif', 'tumu'])],
        ]);

        $query = ProductSearch::query($filters['q'] ?? null)
            ->with(['unit', 'category'])
            ->withSum('stocks as total_quantity', 'quantity')
            ->when(! empty($filters['kategori']), fn ($q) => $q->where('category_id', (int) $filters['kategori']))
            ->when(($filters['durum'] ?? 'etkin') === 'etkin', fn ($q) => $q->where('is_active', true))
            ->when(($filters['durum'] ?? '') === 'pasif', fn ($q) => $q->where('is_active', false))
            ->orderBy('name');

        return view('panel.stock.products.index', [
            'products' => $query->paginate(30)->withQueryString(),
            'filters' => $filters,
            'categories' => ProductCategory::query()->orderBy('name')->get(),
            'canManage' => RequirePermission::allows($this->actor($request), ['stok.yonet']),
            'seesCost' => $this->seesCost($request),
        ]);
    }

    public function critical(Request $request): View
    {
        return view('panel.stock.products.critical', [
            'products' => ProductSearch::critical()->with('unit')->orderBy('name')->get(),
            'negatives' => ProductStock::query()->with(['product', 'warehouse'])->where('quantity', '<', 0)->orderBy('product_id')->get(),
        ]);
    }

    public function show(Request $request, Product $product): View
    {
        $product->load(['unit', 'category']);

        return view('panel.stock.products.show', [
            'product' => $product,
            'stocks' => ProductStock::query()->with('warehouse.branch')->where('product_id', $product->id)->get()->sortBy(fn ($s) => $s->warehouse?->name)->values(),
            'movements' => StockMovement::query()->with(['warehouse', 'creator'])->where('product_id', $product->id)->orderByDesc('id')->paginate(30),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(),
            'seesCost' => $this->seesCost($request),
            'canManage' => RequirePermission::allows($this->actor($request), ['stok.yonet']),
            'canAdjust' => RequirePermission::allows($this->actor($request), ['stok.sayim']),
        ]);
    }

    public function create(Request $request): View
    {
        return view('panel.stock.products.form', $this->formOptions($request) + ['product' => new Product(['is_stock_tracked' => true, 'price_includes_vat' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);

        return $this->run(
            fn () => $this->products->create($data, $this->actor($request)),
            'Ürün kaydedildi.',
            fn (Product $product) => redirect()->route('panel.stock.products.show', $product),
        );
    }

    public function edit(Request $request, Product $product): View
    {
        return view('panel.stock.products.form', $this->formOptions($request) + ['product' => $product]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $this->validated($request, $product);

        return $this->run(
            fn () => $this->products->update($product, $data, $this->actor($request)),
            'Ürün güncellendi.',
            fn () => redirect()->route('panel.stock.products.show', $product),
        );
    }

    public function toggle(Request $request, Product $product): RedirectResponse
    {
        return $this->run(fn () => $this->products->setActive($product, ! $product->is_active, $this->actor($request)), $product->is_active ? 'Ürün pasifleştirildi.' : 'Ürün etkinleştirildi.');
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        return $this->run(
            fn () => $this->products->delete($product, $this->actor($request)),
            'Ürün silindi.',
            fn () => redirect()->route('panel.stock.products.index'),
        );
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'category_name' => ['required', 'string', 'max:100'],
            'parent_id' => ['nullable', 'integer', Rule::exists('tenant.product_categories', 'id')],
        ], [], ['category_name' => 'kategori adı']);

        return $this->run(fn () => $this->products->addCategory($data['category_name'], isset($data['parent_id']) ? (int) $data['parent_id'] : null, $this->actor($request)), 'Kategori eklendi.');
    }

    public function adjust(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer'],
            'direction' => ['required', Rule::in(['in', 'out'])],
            'quantity' => ['required', 'string', 'max:20'],
            'reason' => ['required', 'string', 'max:255'],
        ], [], ['warehouse_id' => 'depo', 'quantity' => 'miktar', 'reason' => 'gerekçe']);

        $product->loadMissing('unit');

        return $this->run(fn () => $this->adjustments->adjust($product, (int) $data['warehouse_id'], $data['direction'], $data['quantity'], $data['reason'], $this->actor($request)), 'Stok düzeltmesi kaydedildi.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Product $product): array
    {
        $rules = [
            'sku' => ['required', 'string', 'max:50', 'regex:/^[\pL\pN._\/-]+$/u'],
            'name' => ['required', 'string', 'max:255'],
            'barcode' => ['nullable', 'string', 'max:50', 'regex:/^[\pL\pN-]+$/u'],
            'oem_no' => ['nullable', 'string', 'max:50'],
            'brand' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', Rule::exists('tenant.product_categories', 'id')],
            'unit_id' => ['required', 'integer', Rule::exists('tenant.units', 'id')],
            'sale_price' => ['nullable', 'string', 'max:20'],
            'vat_rate' => ['nullable', 'string', 'max:6'],
            'price_includes_vat' => ['nullable', 'boolean'],
            'critical_level' => ['nullable', 'string', 'max:20'],
            'is_stock_tracked' => ['nullable', 'boolean'],
        ];

        if ($this->seesCost($request)) {
            $rules['purchase_price'] = ['nullable', 'string', 'max:20'];
        }

        if ($product === null) {
            $rules += [
                'opening_quantity' => ['nullable', 'string', 'max:20'],
                'opening_cost' => ['nullable', 'required_with:opening_quantity', 'string', 'max:20'],
                'opening_warehouse_id' => ['nullable', 'required_with:opening_quantity', 'integer'],
            ];
        }

        $data = $request->validate($rules, [
            'sku.regex' => 'Stok kodu yalnız harf, rakam, nokta, tire, eğik çizgi ve alt çizgi içerebilir.',
            'barcode.regex' => 'Barkod yalnız harf, rakam ve tire içerebilir.',
            'opening_cost.required_with' => 'Açılış stoku için birim maliyet yazın.',
            'opening_warehouse_id.required_with' => 'Açılış stoku için depo seçin.',
        ], [
            'sku' => 'stok kodu', 'name' => 'ürün adı', 'unit_id' => 'birim', 'sale_price' => 'satış fiyatı',
            'vat_rate' => 'KDV oranı', 'critical_level' => 'kritik seviye', 'purchase_price' => 'alış fiyatı',
            'opening_quantity' => 'açılış miktarı', 'opening_cost' => 'açılış maliyeti',
        ]);

        $data['price_includes_vat'] = $request->boolean('price_includes_vat');
        $data['is_stock_tracked'] = $request->boolean('is_stock_tracked');

        // Maliyet yetkisi olmayan açılış maliyeti giremez: açılış stoku da maliyet bilgisidir.
        if ($product === null && ! $this->seesCost($request)) {
            unset($data['opening_quantity'], $data['opening_cost'], $data['opening_warehouse_id']);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function formOptions(Request $request): array
    {
        return [
            'units' => Unit::query()->orderBy('name')->get(),
            'categories' => ProductCategory::query()->orderBy('name')->get(),
            'warehouses' => Warehouse::query()->with('branch')->where('is_active', true)->orderBy('name')->get(),
            'branches' => Branch::query()->pluck('name', 'id'),
            'seesCost' => $this->seesCost($request),
        ];
    }
}
