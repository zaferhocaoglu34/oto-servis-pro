<?php

namespace App\Modules\Tenancy\Exceptions;

use RuntimeException;

/**
 * İşletme bağlamı kurulmadan işletme veritabanına erişilmeye çalışıldı.
 * Bu bir programlama hatasıdır; sessizce başka bir veritabanına düşmek yerine istek durdurulur.
 */
class TenantContextMissing extends RuntimeException
{
    public static function forConnection(string $connection): self
    {
        return new self("İşletme bağlamı kurulmadan '{$connection}' bağlantısı kullanılamaz.");
    }
}
