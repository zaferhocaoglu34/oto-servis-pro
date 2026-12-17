<?php

namespace App\Modules\Platform\Models;

/**
 * Numara sayaçları. Doğrudan değil, SequenceGenerator üzerinden kullanılır.
 */
class MasterSequence extends MasterModel
{
    protected $table = 'master_sequences';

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
