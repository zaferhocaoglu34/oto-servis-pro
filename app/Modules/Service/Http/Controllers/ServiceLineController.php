<?php

namespace App\Modules\Service\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\Decimal;
use App\Modules\Core\Support\Money;
use App\Modules\Inventory\Models\ProductStock;
use App\Modules\Inventory\Support\ProductSearch;
use App\Modules\Inventory\Support\WarehouseService;
use App\Modules\Service\Enums\LineType;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Models\ServiceOrderItem;
use App\Modules\Service\Support\ServiceLines;
use App\Modules\Service\Support\ServicePermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Servis satırları: ekleme, düzenleme, fiyat ve indirim, silme (taslak), iptal (onaylı) ve teknisyen ataması.
 */
class ServiceLineController extends Controller
{
    private const QUANTITY = ['required', 'regex:/^\d{1,9}([.,]\d{1,3})?$/', 'not_regex:/^0+([.,]0+)?$/'];

    private const PRICE = [
        'unit_price' => ['nullable', 'string', 'max:20'],
        'price_includes_vat' => ['nullable', 'boolean'],
        'vat_rate' => ['nullable', 'string', 'max:6'],
        'discount_type' => ['nullable', 'in:rate,amount'],
        'discount_value' => ['nullable', 'string', 'max:20'],
    ];

    public function __construct(private readonly ServiceLines $lines) {}

    public function store(Request $request, ServiceOrder $order): RedirectResponse
    {
        $employee = $this->actor($request);
        abort_unless($order->isVisibleTo($employee), 404);

        $data = $request->validate([
            'line_type' => ['required', Rule::enum(LineType::class)],
            'labor_definition_id' => ['nullable', 'integer', Rule::exists('tenant.labor_definitions', 'id')->whereNull('deleted_at')],
            'product_id' => ['nullable', 'integer', Rule::exists('tenant.products', 'id')->whereNull('deleted_at')],
            'warehouse_id' => ['nullable', 'integer', Rule::exists('tenant.warehouses', 'id')],
            'product_code' => ['nullable', 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:255'],
            'quantity' => self::QUANTITY,
            'technician_id' => ['nullable', 'integer', Rule::exists('tenant.employees', 'id')->whereNull('deleted_at')],
        ] + self::PRICE, ['quantity.regex' => 'Miktar en fazla 3 ondalık basamaklı bir sayı olmalı.', 'quantity.not_regex' => 'Miktar sıfırdan büyük olmalı.'], ['description' => 'açıklama', 'quantity' => 'miktar']);

        $data['quantity'] = str_replace(',', '.', (string) $data['quantity']);

        // Parça satırında ürün; stok kodu, barkod (okuyucu) veya öneri listesindeki "KOD · Ad" ile seçilir.
        if ($data['line_type'] === LineType::Part->value && empty($data['product_id']) && trim((string) ($data['product_code'] ?? '')) !== '') {
            $data['product_id'] = ProductSearch::resolveCode($data['product_code']);

            if ($data['product_id'] === null) {
                return back()->withInput()->withErrors(['product_code' => 'Bu stok kodu veya barkodla ürün bulunamadı.']);
            }
        }

        if ($data['line_type'] !== LineType::Part->value) {
            unset($data['product_id'], $data['warehouse_id']);
        }

        unset($data['product_code']);

        return $this->run(fn () => $this->lines->add($order, $data, $employee), 'Satır eklendi.');
    }

    /**
     * Parça satırı için ürün arama (stok kodu, barkod, OEM no, ad). Kullanılabilir miktar servisin şubesinin
     * varsayılan deposundandır; maliyet bilgisi dönmez, satış fiyatı yalnız fiyat gören personele döner.
     */
    public function products(Request $request, ServiceOrder $order): JsonResponse
    {
        $employee = $this->actor($request);
        abort_unless($order->isVisibleTo($employee), 404);

        $term = trim((string) $request->query('q', ''));

        if (mb_strlen($term) < 2) {
            return response()->json(['items' => []]);
        }

        $seesPrices = ServicePermissions::seesPrices($employee);
        $warehouse = WarehouseService::defaultFor((int) $order->branch_id);
        $products = ProductSearch::query(mb_substr($term, 0, 100))->with('unit')->where('is_active', true)->limit(15)->get();
        $stocks = $warehouse === null ? collect() : ProductStock::query()->where('warehouse_id', $warehouse->id)->whereIn('product_id', $products->pluck('id'))->pluck('quantity', 'product_id');

        return response()->json([
            'warehouse' => $warehouse?->name,
            'items' => $products->map(fn ($p) => [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'oem_no' => $p->oem_no,
                'unit' => $p->unit?->name,
                'tracked' => $p->is_stock_tracked,
                'available' => $p->is_stock_tracked ? Decimal::forDisplay((string) ($stocks[$p->id] ?? '0')) : null,
                'short' => $p->is_stock_tracked && Decimal::cmp((string) ($stocks[$p->id] ?? '0'), '0') <= 0,
            ] + ($seesPrices ? ['price' => Money::format((string) $p->sale_price).($p->price_includes_vat ? '' : ' + KDV')] : []))->values(),
        ]);
    }

    public function update(Request $request, ServiceOrder $order, ServiceOrderItem $line): RedirectResponse
    {
        $employee = $this->actor($request);
        abort_unless($order->isVisibleTo($employee), 404);

        $data = $request->validate([
            'description' => ['required', 'string', 'max:255'],
            'quantity' => self::QUANTITY,
            'technician_id' => ['nullable', 'integer', Rule::exists('tenant.employees', 'id')->whereNull('deleted_at')],
        ], ['quantity.regex' => 'Miktar en fazla 3 ondalık basamaklı bir sayı olmalı.', 'quantity.not_regex' => 'Miktar sıfırdan büyük olmalı.'], ['description' => 'açıklama', 'quantity' => 'miktar']);

        $data['quantity'] = str_replace(',', '.', (string) $data['quantity']);

        if (! $request->has('technician_id')) {
            unset($data['technician_id']);
        }

        return $this->run(fn () => $this->lines->update($line, $data, $employee), 'Satır güncellendi.');
    }

    /** Birim fiyat, KDV ve satır indirimi (servis.yonet). */
    public function price(Request $request, ServiceOrder $order, ServiceOrderItem $line): RedirectResponse
    {
        $employee = $this->actor($request);
        abort_unless($order->isVisibleTo($employee), 404);
        $data = $request->validate(self::PRICE);

        return $this->run(fn () => $this->lines->price($line, $data, $employee), 'Satır fiyatı güncellendi.');
    }

    /** Genel indirim veya bütün indirimleri kaldırma (servis.yonet + servis.indirim). */
    public function discount(Request $request, ServiceOrder $order): RedirectResponse
    {
        $employee = $this->actor($request);
        abort_unless($order->isVisibleTo($employee), 404);

        if ($request->boolean('clear')) {
            return $this->run(fn () => $this->lines->generalDiscount($order, null, null, $employee), 'İndirimler kaldırıldı.');
        }

        $data = $request->validate([
            'general_discount_type' => ['required', 'in:rate,amount'],
            'general_discount' => ['required', 'string', 'max:20'],
        ], [], ['general_discount' => 'indirim']);

        return $this->run(fn () => $this->lines->generalDiscount($order, $data['general_discount_type'], $data['general_discount'], $employee), 'Genel indirim satırlara dağıtıldı.');
    }

    public function assign(Request $request, ServiceOrder $order, ServiceOrderItem $line): RedirectResponse
    {
        $employee = $this->actor($request);
        abort_unless($order->isVisibleTo($employee), 404);

        $technicianId = $request->validate([
            'technician_id' => ['nullable', 'integer', Rule::exists('tenant.employees', 'id')->whereNull('deleted_at')],
        ])['technician_id'] ?? null;

        return $this->run(fn () => $this->lines->assign($line, $technicianId === null ? null : (int) $technicianId, $employee), 'Teknisyen ataması güncellendi.');
    }

    public function destroy(Request $request, ServiceOrder $order, ServiceOrderItem $line): RedirectResponse
    {
        $employee = $this->actor($request);
        abort_unless($order->isVisibleTo($employee), 404);

        return $this->run(fn () => $this->lines->delete($line, $employee), 'Satır silindi.');
    }

    public function cancel(Request $request, ServiceOrder $order, ServiceOrderItem $line): RedirectResponse
    {
        $employee = $this->actor($request);
        abort_unless($order->isVisibleTo($employee), 404);

        return $this->run(fn () => $this->lines->cancel($line, $employee), 'Satır iptal edildi.');
    }

    private function run(callable $action, string $message): RedirectResponse
    {
        try {
            $action();
        } catch (BusinessRuleViolation $e) {
            return back()->withInput()->withErrors([$e->field === 'form' ? 'line' : $e->field => $e->getMessage()]);
        }

        return back()->with('status', $message);
    }

    private function actor(Request $request): Employee
    {
        /** @var Employee */
        return $request->attributes->get('employee');
    }
}
