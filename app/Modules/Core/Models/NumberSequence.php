<?php

namespace App\Modules\Core\Models;

use App\Modules\Tenancy\Models\TenantModel;

/**
 * İşletme numara sayacı (müşteri no, servis takip no, tahsilat no…).
 * Yalnızca TenantSequenceGenerator üzerinden artırılır.
 */
class NumberSequence extends TenantModel
{
    protected $table = 'number_sequences';

    protected $fillable = [
        'key',
        'period',
        'last_value',
    ];

    protected function casts(): array
    {
        return [
            'last_value' => 'integer',
        ];
    }
}
