<?php

namespace App\Modules\Service\Events;

use App\Modules\Service\Enums\ServiceStatus;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Servis durumu değişti. Transaction kesinleştikten sonra yayımlanır; WhatsApp bildirimleri
 * (Aşama 12) bu olaya bağlanacak. Bu aşamada dinleyicisi yoktur.
 */
class ServiceStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $serviceOrderId,
        public readonly ?ServiceStatus $from,
        public readonly ServiceStatus $to,
    ) {}
}
