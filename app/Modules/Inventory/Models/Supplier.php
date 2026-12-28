<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Platform\Models\Concerns\HasPublicUuid;
use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Tedarikçi kartı (TD-00001). Kart açılınca tedarikçi carisi de açılır. */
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
