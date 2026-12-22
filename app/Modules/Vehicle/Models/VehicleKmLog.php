<?php

namespace App\Modules\Vehicle\Models;

use App\Modules\Core\Models\Employee;
use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kilometre geçmişi. Geri giden kilometre is_rollback_warning ile işaretlenir.
 */
class VehicleKmLog extends TenantModel
{
    public $timestamps = false;

    protected $table = 'vehicle_km_logs';

    protected $fillable = ['vehicle_id', 'km', 'source_type', 'source_id', 'is_rollback_warning', 'recorded_by', 'recorded_at'];

    protected function casts(): array
    {
        return ['km' => 'integer', 'is_rollback_warning' => 'boolean', 'recorded_at' => 'datetime'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'recorded_by')->withTrashed();
    }
}
