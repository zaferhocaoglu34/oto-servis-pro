<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Inventory\Enums\MovementType;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Ürün kartı ve kategori işlemleri. Miktar ve ortalama maliyet karttan değişmez (yalnız StockLedger);
 * açılış stoku kartla aynı transaction'da açılış hareketi olarak yazılır.
 */
class ProductService
{
    private const VAT_SETTING = 'vergi.varsayilan_kdv_orani';

    public function __construct(
        private readonly StockLedger $ledger,
        private readonly ActivityLogger $activity,
        private readonly TenantSettings $settings,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function create(array $data, Employee $actor): Product
    {
        $sku = self::normalizeSku((string) $data['sku']);

        if (Product::withTrashed()->where('sku', $sku)->exists()) {
            throw new BusinessRuleViolation('Bu stok kodu başka bir üründe kullanılıyor.', 'sku');
        }

        $unit = Unit::query()->findOrFail((int) $data['unit_id']);
        $tracked = (bool) ($data['is_stock_tracked'] ?? true);
        $opening = null;

        if ($tracked && isset($data['opening_quantity']) && trim((string) $data['opening_quantity']) !== '') {
            $opening = [
                'quantity' => Quantity::positive($data['opening_quantity'], $unit, 'opening_quantity'),
                'cost' => Quantity::money($data['opening_cost'] ?? '', 'opening_cost', 4),
                'warehouse' => Warehouse::query()->where('is_active', true)->findOrFail((int) ($data['opening_warehouse_id'] ?? 0)),
            ];
        }

        return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($data, $sku, $tracked, $opening, $actor): Product {
            try {
                $product = Product::query()->create($this->attributes($data) + [
                    'sku' => $sku,
                    'is_stock_tracked' => $tracked,
                    'is_active' => true,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new BusinessRuleViolation('Bu stok kodu başka bir üründe kullanılıyor.', 'sku');
            }

            if ($opening !== null) {
                $this->ledger->post([new StockEntry($product->id, $opening['warehouse']->id, MovementType::Opening, $opening['quantity'], $opening['cost'], 'product', $product->id, 'Açılış stoku')], $actor, true);
            }

            $this->activity->log('stock.product_created', $product, null, ['sku' => $sku, 'name' => $product->name, 'opening_quantity' => $opening['quantity'] ?? null], $actor);

            return $product;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(Product $product, array $data, Employee $actor): void
    {
        $sku = self::normalizeSku((string) $data['sku']);

        if (Product::withTrashed()->where('sku', $sku)->whereKeyNot($product->id)->exists()) {
            throw new BusinessRuleViolation('Bu stok kodu başka bir üründe kullanılıyor.', 'sku');
        }

        $tracked = (bool) ($data['is_stock_tracked'] ?? true);

        if ($tracked !== $product->is_stock_tracked && StockMovement::query()->where('product_id', $product->id)->exists()) {
            throw new BusinessRuleViolation('Hareketi olan üründe stok takibi değiştirilemez.', 'is_stock_tracked');
        }

        $product->fill($this->attributes($data) + ['sku' => $sku, 'is_stock_tracked' => $tracked, 'updated_by' => $actor->id]);
        $changed = array_values(array_diff(array_keys($product->getDirty()), ['updated_by']));

        try {
            $product->save();
        } catch (UniqueConstraintViolationException) {
            throw new BusinessRuleViolation('Bu stok kodu başka bir üründe kullanılıyor.', 'sku');
        }

        if ($changed !== []) {
            $this->activity->log('stock.product_updated', $product, null, ['fields' => $changed], $actor);
        }
    }

    public function setActive(Product $product, bool $active, Employee $actor): void
    {
        $product->forceFill(['is_active' => $active, 'updated_by' => $actor->id])->save();
        $this->activity->log($active ? 'stock.product_activated' : 'stock.product_deactivated', $product, null, null, $actor);
    }

    /** Hareketi veya belgesi olmayan ürün silinir (yumuşak silme); olan ürün pasifleştirilir. */
    public function delete(Product $product, Employee $actor): void
    {
        $used = StockMovement::query()->where('product_id', $product->id)->exists()
            || DB::connection(TenantContext::CONNECTION)->table('purchase_invoice_items')->where('product_id', $product->id)->exists()
            || DB::connection(TenantContext::CONNECTION)->table('service_order_items')->where('product_id', $product->id)->exists();

        if ($used) {
            throw new BusinessRuleViolation('Hareketi veya belgesi olan ürün silinemez; pasifleştirin.');
        }

        $product->delete();
        $this->activity->log('stock.product_deleted', $product, ['sku' => $product->sku, 'name' => $product->name], null, $actor);
    }

    public function addCategory(string $name, ?int $parentId, Employee $actor): ProductCategory
    {
        try {
            $category = ProductCategory::query()->create([
                'name' => trim($name),
                'parent_id' => $parentId,
                'sort_order' => (int) ProductCategory::query()->max('sort_order') + 1,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new BusinessRuleViolation('Bu adda bir kategori zaten var.', 'category_name');
        }

        $this->activity->log('stock.category_created', $category, null, ['name' => $category->name], $actor);

        return $category;
    }

    public static function normalizeSku(string $sku): string
    {
        return mb_strtoupper(trim($sku), 'UTF-8');
    }

    /**
     * Formdan gelen kart alanları. Alış fiyatı yalnız maliyet yetkisiyle gelir (denetleyici süzer).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $clean = fn (string $key, int $max): ?string => ($v = trim((string) ($data[$key] ?? ''))) === '' ? null : mb_substr($v, 0, $max);

        $attributes = [
            'name' => mb_substr(trim((string) $data['name']), 0, 255),
            'barcode' => $clean('barcode', 50),
            'oem_no' => $clean('oem_no', 50) === null ? null : mb_strtoupper((string) $clean('oem_no', 50), 'UTF-8'),
            'brand' => $clean('brand', 100),
            'category_id' => empty($data['category_id']) ? null : (int) $data['category_id'],
            'unit_id' => (int) $data['unit_id'],
            'sale_price' => Quantity::money(($data['sale_price'] ?? '') === '' ? '0' : $data['sale_price'], 'sale_price'),
            'price_includes_vat' => (bool) ($data['price_includes_vat'] ?? true),
            'vat_rate' => Quantity::money(($data['vat_rate'] ?? '') === '' ? (string) $this->settings->get(self::VAT_SETTING, 20) : $data['vat_rate'], 'vat_rate'),
            'critical_level' => ($data['critical_level'] ?? '') === '' ? null : Quantity::nonNegative($data['critical_level'], null, 'critical_level'),
        ];

        if (array_key_exists('purchase_price', $data)) {
            $attributes['purchase_price'] = ($data['purchase_price'] ?? '') === '' ? null : Quantity::money($data['purchase_price'], 'purchase_price');
        }

        return $attributes;
    }
}
