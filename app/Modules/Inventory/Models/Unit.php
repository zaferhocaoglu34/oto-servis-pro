<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Tenancy\Models\TenantModel;

/** Birim (Adet, Litre…). Ondalıksız birimde miktar tam sayı olmalıdır. */
class Unit extends TenantModel
{
    protected $table = 'units';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['allows_decimal' => 'boolean'];
    }
}
