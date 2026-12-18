<?php

namespace App\Modules\Core\Models;

use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Bir kayda ait özel alan değeri.
 */
class CustomFieldValue extends TenantModel
{
    protected $table = 'custom_field_values';

    protected $fillable = [
        'definition_id',
        'entity_type',
        'entity_id',
        'value',
    ];

    public function definition(): BelongsTo
    {
        return $this->belongsTo(CustomFieldDefinition::class, 'definition_id');
    }

    public function entity(): MorphTo
    {
        return $this->morphTo();
    }
}
