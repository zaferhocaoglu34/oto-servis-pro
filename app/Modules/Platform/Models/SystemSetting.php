<?php

namespace App\Modules\Platform\Models;

/**
 * Platform geneli ayar.
 */
class SystemSetting extends MasterModel
{
    protected $table = 'system_settings';

    protected $fillable = [
        'key',
        'value',
        'is_encrypted',
        'description',
        'updated_by_admin_id',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'array',
            'is_encrypted' => 'boolean',
        ];
    }
}
