<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Enums\SettingType;
use App\Modules\Tenancy\Models\TenantModel;

/**
 * İşletme ayarı (anahtar → JSON değer).
 */
class Setting extends TenantModel
{
    protected $table = 'settings';

    protected $fillable = [
        'key',
        'value',
        'type',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'json',
            'type' => SettingType::class,
        ];
    }
}
