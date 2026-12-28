<?php

namespace App\Modules\Service\Models;

use App\Modules\Appointment\Models\Appointment;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Document;
use App\Modules\Core\Models\Employee;
use App\Modules\Customer\Models\Customer;
use App\Modules\Panel\Http\Middleware\RequirePermission;
use App\Modules\Panel\Support\PanelAccess;
use App\Modules\Service\Enums\LineStatus;
use App\Modules\Service\Enums\ServicePriority;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Tenancy\Models\TenantModel;
use App\Modules\Vehicle\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Servis kaydı (iş emri). Açıldığı andaki müşteriyi ve şubeyi saklar. Kayıtlar yalnız Service
 * modülünün servis sınıfları üzerinden değişir; durum ancak ServiceStateMachine ile ilerler.
 *
 * @property ServiceStatus $status
 * @property ServicePriority $priority
 */
class ServiceOrder extends TenantModel
{
    protected $table = 'service_orders';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => ServiceStatus::class,
            'priority' => ServicePriority::class,
            'intake_km' => 'integer',
            'delivery_km' => 'integer',
            'promised_at' => 'datetime',
            'received_at' => 'datetime',
            'completed_at' => 'datetime',
            'delivered_at' => 'datetime',
            'closed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'is_locked' => 'boolean',
            'lock_version' => 'integer',
            'revision_no' => 'integer',
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'vat_total' => 'decimal:2',
            'grand_total' => 'decimal:2',
        ];
    }

    /** Teslim edilmiş, kapanmış ve revizyon için kilidi açılmış servis (Aşama 8). */
    public function isUnderRevision(): bool
    {
        return $this->status === ServiceStatus::Delivered && $this->closed_at !== null && ! $this->is_locked;
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * Personelin görebildiği servisler: servis.goruntule izni olmayan, yalnız servis.atanan izni olan
     * personel yalnız kendisine satır atanmış servisleri; şube kısıtı (plan, 7. karar) sahip ve yönetici dışındakilere.
     *
     * @param  Builder<ServiceOrder>  $query
     */
    public function scopeVisibleTo(Builder $query, Employee $employee): void
    {
        if (! RequirePermission::allows($employee, ['servis.goruntule'])) {
            $query->whereExists(function ($q) use ($employee): void {
                $q->selectRaw('1')->from('service_order_items')
                    ->whereColumn('service_order_items.service_order_id', 'service_orders.id')
                    ->where('service_order_items.technician_id', $employee->id)
                    ->where('service_order_items.status', '!=', LineStatus::Cancelled->value);
            });
        }

        if (! PanelAccess::seesAllBranches($employee)) {
            $query->whereIn('branch_id', $employee->branches()->pluck('branches.id'));
        }
    }

    public function isVisibleTo(Employee $employee): bool
    {
        return self::query()->whereKey($this->id)->visibleTo($employee)->exists();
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
    public function advisor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'advisor_id')->withTrashed();
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return HasMany<ServiceOrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ServiceOrderItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Rota bağlamada satırın bu servise ait olduğunu denetlemek için (scopeBindings: {order}/{line}).
     *
     * @return HasMany<ServiceOrderItem, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(ServiceOrderItem::class);
    }

    /** @return HasMany<ServiceOrderStatusHistory, $this> */
    public function history(): HasMany
    {
        return $this->hasMany(ServiceOrderStatusHistory::class)->orderBy('id');
    }

    /** @return HasOne<ServiceInspection, $this> */
    public function inspection(): HasOne
    {
        return $this->hasOne(ServiceInspection::class);
    }

    /** @return HasOne<ServiceTrackingLink, $this> */
    public function trackingLink(): HasOne
    {
        return $this->hasOne(ServiceTrackingLink::class);
    }

    /** @return HasMany<ServiceApproval, $this> */
    public function approvals(): HasMany
    {
        return $this->hasMany(ServiceApproval::class)->orderBy('id');
    }

    /** @return MorphMany<Document, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->orderBy('id');
    }
}
