<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Platform\Models\Concerns\HasPublicUuid;
use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Ürün (parça) kartı. Miktar product_stocks'ta depo bazında tutulur ve yalnız StockLedger ile değişir;
 * ortalama maliyet ürün bazındadır (tüm depolar).
 */
class Product extends TenantModel
{
    use HasPublicUuid;
    use SoftDeletes;

    protected $table = 'products';

    protected $guarded = ['id', 'uuid', 'average_cost'];

    protected $hidden = ['purchase_price', 'average_cost'];

    protected function casts(): array
    {
        return [
            'purchase_price' => 'decimal:2',
            'sale_price' => 'decimal:2',
            'vat_rate' => 'decimal:2',
            'critical_level' => 'decimal:3',
            'average_cost' => 'decimal:4',
            'price_includes_vat' => 'boolean',
            'is_stock_tracked' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<ProductCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    /** @return HasMany<ProductStock, $this> */
    public function stocks(): HasMany
    {
        return $this->hasMany(ProductStock::class);
    }

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function label(): string
    {
        return $this->sku.' · '.$this->name;
    }
}
