<?php

namespace App\Modules\Tenancy\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * İşletme veritabanı (servis_NNNNNN) modellerinin tabanı.
 * Bağlantı açıkça "tenant"tır; bağlam kurulmadan kullanılırsa TenantContextMissing atılır.
 */
abstract class TenantModel extends Model
{
    protected $connection = 'tenant';
}
