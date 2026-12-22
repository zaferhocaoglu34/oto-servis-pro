<?php

namespace App\Modules\Vehicle\Models;

use App\Modules\Customer\Models\Customer;
use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Araç sahiplik geçmişi; açık kayıt (ended_at boş) güncel sahiptir.
 */
class VehicleOwnership extends TenantModel
{
    public const UPDATED_AT = null;

    protected $table = 'vehicle_ownerships';

    protected $fillable = ['vehicle_id', 'customer_id', 'started_at', 'ended_at', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }
}
