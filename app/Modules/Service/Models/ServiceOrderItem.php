<?php

namespace App\Modules\Service\Models;

use App\Modules\Core\Models\Employee;
use App\Modules\Service\Enums\LineStatus;
use App\Modules\Service\Enums\LineType;
use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Servis satırı. Bu aşamada fiyat alanları 0 yazılır ve gösterilmez (fiyatlandırma Aşama 8).
 *
 * @property LineType $line_type
 * @property LineStatus $status
 */
class ServiceOrderItem extends TenantModel
{
    protected $table = 'service_order_items';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'line_type' => LineType::class,
            'status' => LineStatus::class,
            'quantity' => 'decimal:3',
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
