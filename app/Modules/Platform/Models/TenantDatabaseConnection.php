<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Enums\MigrationStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * İşletmenin veritabanı bağlantı bilgisi; parola şifreli saklanır.
 */
class TenantDatabaseConnection extends MasterModel
{
    protected $table = 'tenant_database_connections';

    protected $fillable = [
        'tenant_id',
        'database_server_id',
        'database_name',
        'username',
        'password',
        'schema_version',
        'migrated_at',
        'migration_status',
        'last_migration_error',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'migrated_at' => 'datetime',
            'migration_status' => MigrationStatus::class,
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<DatabaseServer, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(DatabaseServer::class, 'database_server_id');
    }
}
