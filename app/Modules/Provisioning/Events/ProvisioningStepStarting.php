<?php

namespace App\Modules\Provisioning\Events;

use App\Modules\Platform\Enums\ProvisioningStep;
use App\Modules\Platform\Models\Tenant;

/**
 * Bir kurulum adımı çalışmaya başlamadan hemen önce yayınlanır.
 */
final readonly class ProvisioningStepStarting
{
    public function __construct(public ?Tenant $tenant, public ProvisioningStep $step) {}
}
