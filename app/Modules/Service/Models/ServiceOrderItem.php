<?php

namespace App\Modules\Service\Models;

use App\Modules\Core\Models\Employee;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Service\Enums\LineStatus;
use App\Modules\Service\Enums\LineType;
use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Servis satırı. Fiyat ve KDV satıra eklendiği andaki kart değeridir; line_subtotal KDV hariç, line_total KDV dahil
 * (indirim sonrası) tutardır. Fiyatları yalnız servis.goruntule yetkisi görür.
 * Parça satırı ürüne bağlıysa onayda stoktan düşer; unit_cost çıkış maliyetidir (yalnız maliyet yetkisiyle görünür).
 *
 * @property LineType $line_type
 * @property LineStatus $status
 */
class ServiceOrderItem extends TenantModel
{
    protected $table = 'service_order_items';

    protected $guarded = ['id'];

    protected $hidden = ['unit_cost'];

    protected function casts(): array
    {
        return [
            'line_type' => LineType::class,
            'status' => LineStatus::class,
            'quantity' => 'decimal:3',
            'unit_cost' => 'decimal:4',
            'unit_price' => 'decimal:2',
            'discount_rate' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'vat_rate' => 'decimal:2',
            'price_includes_vat' => 'boolean',
            'line_subtotal' => 'decimal:2',
            'line_vat' => 'decimal:2',
            'line_total' => 'decimal:2',
            'confirmed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ServiceOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class, 'service_order_id');
    }

    /** @return BelongsTo<Employee, $this> */
    public function technician(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'technician_id')->withTrashed();
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<LaborDefinition, $this> */
    public function laborDefinition(): BelongsTo
    {
        return $this->belongsTo(LaborDefinition::class);
    }

    /** Miktarı gereksiz sıfırlar olmadan yazar: 1.000 → 1, 2.500 → 2,5. */
    public function quantityForDisplay(): string
    {
        $value = rtrim(rtrim((string) $this->quantity, '0'), '.');

        return str_replace('.', ',', $value === '' ? '0' : $value);
    }
}
