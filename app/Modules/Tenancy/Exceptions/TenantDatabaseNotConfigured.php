<?php

namespace App\Modules\Tenancy\Exceptions;

use RuntimeException;

/**
 * İşletmenin veritabanı bağlantı kaydı yok veya sunucusu pasif.
 */
class TenantDatabaseNotConfigured extends RuntimeException
{
    public static function forTenant(string $code): self
    {
        return new self("{$code} kodlu işletmenin veritabanı bağlantısı tanımlı değil veya kullanılamıyor.");
    }
}
