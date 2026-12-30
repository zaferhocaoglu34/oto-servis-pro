<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\Decimal;
use App\Modules\Inventory\Enums\PurchaseStatus;
use App\Modules\Inventory\Http\Controllers\Concerns\RunsStockActions;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\PurchaseInvoice;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Support\ProductSearch;
use App\Modules\Inventory\Support\PurchaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Alış faturaları (stok.yonet + maliyet.goruntule). Alış fiyatı maliyet bilgisi olduğundan
 * ekranın tamamı maliyet yetkisi ister.
 */
class PurchaseController extends Controller
{
    use RunsStockActions;

    /** Fatura tarihi işletmenin yerel gününe göre denetlenir; uygulama saati UTC'dir. */
    private const TIMEZONE = 'Europe/Istanbul';

    public function __construct(private readonly PurchaseService $purchases) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'durum' => ['nullable', Rule::enum(PurchaseStatus::class)],
            'tedarikci' => ['nullable', 'uuid'],
        ]);

        return view('panel.stock.purchases.index', [
            'invoices' => PurchaseInvoice::query()->with(['supplier', 'warehouse'])
                ->when(! empty($filters['durum']), fn ($q) => $q->where('status', $filters['durum']))
                ->when(! empty($filters['tedarikci']), fn ($q) => $q->whereHas('supplier', fn ($s) => $s->where('uuid', $filters['tedarikci'])))
                ->orderByDesc('invoice_date')->orderByDesc('id')->paginate(30)->withQueryString(),
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        return view('panel.stock.purchases.form', $this->options() + ['invoice' => new PurchaseInvoice(['invoice_date' => now(self::TIMEZONE)->toDateString()]), 'items' => []]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $items] = $this->validated($request);

        return $this->run(
            fn () => $this->purchases->createDraft($data, $items, $this->actor($request)),
            'Taslak alış faturası kaydedildi. Stoka girmesi için kesinleştirin.',
            fn (PurchaseInvoice $invoice) => redirect()->route('panel.stock.purchases.show', $invoice),
        );
    }

    public function show(PurchaseInvoice $purchase): View
    {
        $purchase->load(['supplier', 'warehouse.branch', 'items.product.unit', 'poster']);

        return view('panel.stock.purchases.show', ['invoice' => $purchase]);
    }

    public function edit(PurchaseInvoice $purchase): View|RedirectResponse
    {
        if ($purchase->status !== PurchaseStatus::Draft) {
            return redirect()->route('panel.stock.purchases.show', $purchase)->with('warning', 'Yalnız taslak fatura düzenlenebilir.');
        }

        $purchase->load('items.product');
        $items = $purchase->items->map(fn ($item) => [
            'product_id' => $item->product_id,
            'product_label' => $item->product?->label(),
            'quantity' => Decimal::forInput((string) $item->quantity),
            'unit_price' => Decimal::forInput((string) $item->unit_price),
            'discount_amount' => Decimal::forInput((string) $item->discount_amount),
            'vat_rate' => Decimal::forInput((string) $item->vat_rate),
        ])->all();

        return view('panel.stock.purchases.form', $this->options() + ['invoice' => $purchase, 'items' => $items]);
    }

    public function update(Request $request, PurchaseInvoice $purchase): RedirectResponse
    {
        [$data, $items] = $this->validated($request);

        return $this->run(
            fn () => $this->purchases->updateDraft($purchase, $data, $items, $this->actor($request)),
            'Taslak güncellendi.',
            fn () => redirect()->route('panel.stock.purchases.show', $purchase),
        );
    }

    public function post(Request $request, PurchaseInvoice $purchase): RedirectResponse
    {
        return $this->run(fn () => $this->purchases->post($purchase, $this->actor($request)), 'Fatura kesinleşti; ürünler stoka girdi.');
    }

    public function cancel(Request $request, PurchaseInvoice $purchase): RedirectResponse
    {
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => 'iptal gerekçesi'])['reason'];

        return $this->run(fn () => $this->purchases->cancel($purchase, $reason, $this->actor($request)), 'Fatura iptal edildi.');
    }

    /** @return array{0: array<string, mixed>, 1: list<array<string, mixed>>} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists('tenant.suppliers', 'id')->whereNull('deleted_at')],
            'warehouse_id' => ['required', 'integer', Rule::exists('tenant.warehouses', 'id')],
            'invoice_no' => ['required', 'string', 'max:50'],
            'invoice_date' => ['required', 'date', 'before_or_equal:'.now(self::TIMEZONE)->toDateString()],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'note' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.product_code' => ['nullable', 'string', 'max:300'],
            'items.*.quantity' => ['nullable', 'string', 'max:20'],
            'items.*.unit_price' => ['nullable', 'string', 'max:20'],
            'items.*.discount_amount' => ['nullable', 'string', 'max:20'],
            'items.*.vat_rate' => ['nullable', 'string', 'max:6'],
        ], ['items.required' => 'En az bir satır ekleyin.'], [
            'supplier_id' => 'tedarikçi', 'warehouse_id' => 'depo', 'invoice_no' => 'fatura no', 'invoice_date' => 'fatura tarihi', 'due_date' => 'vade tarihi',
        ]);

        // Tamamen boş bırakılan satırlar (formdaki yedek satırlar) atlanır.
        $items = array_values(array_filter($data['items'], fn ($i) => ! empty($i['product_id']) || trim((string) ($i['product_code'] ?? '')) !== '' || trim((string) ($i['quantity'] ?? '')) !== '' || trim((string) ($i['unit_price'] ?? '')) !== ''));
        $items = array_map(function (array $i): array {
            $i['product_id'] = ! empty($i['product_id']) ? (int) $i['product_id'] : ProductSearch::resolveCode($i['product_code'] ?? null);
            unset($i['product_code']);

            return $i;
        }, $items);
        unset($data['items']);

        return [$data, $items];
    }

    /** @return array<string, mixed> */
    private function options(): array
    {
        return [
            'suppliers' => Supplier::query()->orderBy('company_name')->get(['id', 'uuid', 'supplier_no', 'company_name']),
            'warehouses' => Warehouse::query()->with('branch')->where('is_active', true)->orderBy('name')->get(),
            'products' => Product::query()->where('is_active', true)->orderBy('name')->get(['id', 'sku', 'name', 'barcode', 'vat_rate']),
        ];
    }
}
