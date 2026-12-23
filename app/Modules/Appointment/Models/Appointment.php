<?php

namespace App\Modules\Appointment\Models;

use App\Modules\Appointment\Enums\AppointmentStatus;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Customer\Models\Customer;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Tenancy\Models\TenantModel;
use App\Modules\Vehicle\Models\Vehicle;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Randevu. Kayıtlı müşteri/araç ya da yalnız iletişim bilgisiyle açılabilir; araç gelince servise dönüşür.
 *
 * @property AppointmentStatus $status
 */
class Appointment extends TenantModel
{
    protected $table = 'appointments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => AppointmentStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    /** @return BelongsTo<Employee, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'assigned_employee_id')->withTrashed();
    }

    /** @return BelongsTo<ServiceOrder, $this> */
    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    public function contactLabel(): string
    {
        return $this->customer !== null ? $this->customer->display_name : (string) $this->contact_name;
    }
}
