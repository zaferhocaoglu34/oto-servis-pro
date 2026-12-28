<?php

namespace App\Modules\Service\Models;

use App\Modules\Core\Models\Employee;
use App\Modules\Service\Enums\ApprovalChannel;
use App\Modules\Service\Enums\ApprovalStatus;
use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Müşteri onayı kaydı. Tutar, onaya sunulan taslak satırların KDV dahil toplamıdır.
 *
 * @property ApprovalStatus $status
 * @property ApprovalChannel $channel
 */
class ServiceApproval extends TenantModel
{
    protected $table = 'service_approvals';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'channel' => ApprovalChannel::class,
            'status' => ApprovalStatus::class,
            'amount' => 'decimal:2',
            'requested_at' => 'datetime',
            'responded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'recorded_by')->withTrashed();
    }
}
