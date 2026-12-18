<?php

namespace App\Modules\Provisioning\Events;

use App\Modules\Platform\Enums\ProvisioningStep;
use App\Modules\Platform\Models\Tenant;

/**
 * Adımın işi yapıldıktan sonra, adım "tamamlandı" olarak işaretlenmeden hemen önce yayınlanır.
 * Testler bu noktada kesinti oluşturarak adımların tekrar çalıştırılabilirliğini doğrular.
 */
final readonly class ProvisioningStepFinishing
{
    public function __construct(public Tenant $tenant, public ProvisioningStep $step) {}
}
