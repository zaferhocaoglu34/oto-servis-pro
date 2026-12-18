<?php

namespace App\Modules\Provisioning\Exceptions;

use RuntimeException;

/**
 * Yeni işletme kabul eden, kapasitesi dolmamış aktif veritabanı sunucusu yok.
 */
class NoDatabaseServerAvailable extends RuntimeException
{
    public static function make(): self
    {
        return new self('Yeni işletme kabul eden uygun bir veritabanı sunucusu yok. platform:add-database-server ile sunucu ekleyin.');
    }
}
