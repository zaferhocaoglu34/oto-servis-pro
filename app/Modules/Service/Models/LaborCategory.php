<?php

namespace App\Modules\Service\Models;

use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LaborCategory extends TenantModel
{
    protected $table = 'labor_categories';

    protected $fillable = ['name', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasMany<LaborDefinition, $this> */
    public function definitions(): HasMany
    {
        return $this->hasMany(LaborDefinition::class, 'category_id')->orderBy('name');
    }
}
