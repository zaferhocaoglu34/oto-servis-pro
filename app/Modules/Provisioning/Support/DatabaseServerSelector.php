<?php

namespace App\Modules\Provisioning\Support;

use App\Modules\Platform\Models\DatabaseServer;
use App\Modules\Provisioning\Exceptions\NoDatabaseServerAvailable;

/**
 * Yeni işletme için en az yüklü, yeni işletme kabul eden aktif sunucuyu seçer.
 */
class DatabaseServerSelector
{
    public function select(): DatabaseServer
    {
        return DatabaseServer::query()
            ->where('is_active', true)
            ->where('accepting_new', true)
            ->withCount('connections')
            ->get()
            ->filter(fn (DatabaseServer $server) => $server->connections_count < $server->max_tenants)
            ->sortBy([['connections_count', 'asc'], ['id', 'asc']])
            ->first()
            ?? throw NoDatabaseServerAvailable::make();
    }
}
