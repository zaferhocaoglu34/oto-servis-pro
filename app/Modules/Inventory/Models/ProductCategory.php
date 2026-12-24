<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductCategory extends TenantModel
{
    protected $table = 'product_categories';

    protected $fillable = ['parent_id', 'name', 'sort_order'];

    /** @return BelongsTo<ProductCategory, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'parent_id');
    }
}
