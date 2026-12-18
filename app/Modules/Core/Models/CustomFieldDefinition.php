<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Enums\CustomFieldType;
use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * İşletme türüne göre ek alan tanımı (örn. lastik servisinde ebat).
 */
class CustomFieldDefinition extends TenantModel
{
    protected $table = 'custom_field_definitions';

    protected $fillable = [
        'entity',
        'key',
        'label',
        'field_type',
        'options',
        'is_required',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'field_type' => CustomFieldType::class,
            'options' => 'array',
            'is_required' => 'boolean',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function values(): HasMany
    {
        return $this->hasMany(CustomFieldValue::class, 'definition_id');
    }
}
