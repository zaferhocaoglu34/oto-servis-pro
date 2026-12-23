<?php

namespace App\Modules\Service\Models;

use App\Modules\Core\Models\Employee;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Durum geçmişi. Veritabanı tetikleyicisi güncellemeyi ve silmeyi engeller. */
class ServiceOrderStatusHistory extends TenantModel
{
    public const UPDATED_AT = null;

    protected $table = 'service_order_status_history';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'from_status' => ServiceStatus::class,
            'to_status' => ServiceStatus::class,
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }
}
