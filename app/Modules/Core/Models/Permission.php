<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Spatie\Permission\Models\Permission as SpatiePermission;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\Support\Config;

/**
 * İşletme izni (işletme veritabanında), örn. servis.kapat.
 */
class Permission extends SpatiePermission
{
    protected $connection = 'tenant';

    /**
     * İznin doğrudan sahipleri işletme personelidir (paket varsayılan olarak master User'ı kullanır).
     *
     * @return MorphToMany<Employee, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->morphedByMany(
            Employee::class,
            'model',
            Config::modelHasPermissionsTable(),
            app(PermissionRegistrar::class)->pivotPermission,
            Config::morphKey(),
        );
    }
}
