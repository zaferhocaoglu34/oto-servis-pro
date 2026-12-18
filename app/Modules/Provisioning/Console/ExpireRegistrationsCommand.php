<?php

namespace App\Modules\Provisioning\Console;

use App\Modules\Provisioning\Support\RegistrationService;
use Illuminate\Console\Command;

/**
 * Süresi geçmiş, doğrulanmamış self-service kayıt taleplerini "süresi doldu" yapar
 * (alt alan adı rezervasyonu kalkar). Saatlik zamanlanmıştır.
 */
class ExpireRegistrationsCommand extends Command
{
    protected $signature = 'platform:expire-registrations';

    protected $description = 'Süresi geçmiş kayıt taleplerini kapatır';

    public function handle(RegistrationService $registrations): int
    {
        $count = $registrations->expireStale();
        $this->components->info("{$count} kayıt talebinin süresi doldu.");

        return self::SUCCESS;
    }
}
