<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Enums\FeatureType;

/**
 * Paket özellik kataloğu.
 */
class Feature extends MasterModel
{
    protected $table = 'features';

    protected $fillable = [
        'key',
        'name',
        'type',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'type' => FeatureType::class,
        ];
    }
}
