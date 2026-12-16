<?php

namespace App\Modules\Platform\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * İşletme veritabanlarını barındıran MySQL sunucusu.
 */
class DatabaseServer extends MasterModel
{
    protected $table = 'database_servers';

    protected $fillable = [
        'name',
        'host',
        'port',
        'provisioner_username',
        'provisioner_password',
        'max_tenants',
        'tenant_count',
        'accepting_new',
        'is_active',
    ];

    protected $hidden = [
        'provisioner_password',
    ];

    protected function casts(): array
    {
        return [
            'provisioner_password' => 'encrypted',
            'port' => 'integer',
            'max_tenants' => 'integer',
            'tenant_count' => 'integer',
            'accepting_new' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function connections(): HasMany
    {
        return $this->hasMany(TenantDatabaseConnection::class);
    }
}
