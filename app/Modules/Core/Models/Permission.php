<?php

namespace App\Modules\Core\Models;

use Spatie\Permission\Models\Permission as SpatiePermission;

/**
 * İşletme izni (işletme veritabanında), örn. servis.kapat.
 */
class Permission extends SpatiePermission
{
    protected $connection = 'tenant';
}
