<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Platform\Models\Concerns\HasPublicUuid;
use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Tedarikçi kartı (TD-00001). Tedarikçi carisi Aşama 8'de açılır. */
class Supplier extends TenantModel
{
    use HasPublicUuid;
    use SoftDeletes;

    protected $table = 'suppliers';

    protected $guarded = ['id', 'uuid', 'supplier_no'];

    /** @return HasMany<PurchaseInvoice, $this> */
    public function purchases(): HasMany
    {
        return $this->hasMany(PurchaseInvoice::class);
    }
}
