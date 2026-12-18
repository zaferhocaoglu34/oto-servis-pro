<?php

namespace App\Modules\Provisioning\Exceptions;

use RuntimeException;

/**
 * Aynı işletme için başka bir kurulum süreci şu anda çalışıyor.
 */
class ProvisioningAlreadyRunning extends RuntimeException
{
    public static function forTenant(string $code): self
    {
        return new self("{$code} kodlu işletmenin kurulumu başka bir süreçte devam ediyor.");
    }
}
