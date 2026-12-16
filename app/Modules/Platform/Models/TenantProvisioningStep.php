<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Enums\ProvisioningStep;
use App\Modules\Platform\Enums\StepStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kurulum hattında bir adımın durumu.
 */
class TenantProvisioningStep extends MasterModel
{
    protected $table = 'tenant_provisioning_steps';

    protected $fillable = [
        'tenant_id',
        'step',
        'sequence',
        'status',
        'attempts',
        'started_at',
        'finished_at',
        'last_error',
        'context',
    ];

    protected function casts(): array
    {
        return [
            'step' => ProvisioningStep::class,
            'status' => StepStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'context' => 'array',
            'sequence' => 'integer',
            'attempts' => 'integer',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
