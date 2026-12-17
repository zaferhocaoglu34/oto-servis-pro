<?php

namespace App\Modules\Tenancy\Exceptions;

use RuntimeException;

/**
 * İşletme, verisine erişilemeyecek bir durumda (örneğin verisi silinmiş).
 */
class TenantNotAccessible extends RuntimeException
{
    public static function forTenant(string $code, string $status): self
    {
        return new self("{$code} kodlu işletmenin verisine erişilemez (durum: {$status}).");
    }
}
