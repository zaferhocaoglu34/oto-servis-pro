<?php

namespace App\Modules\Core\Models;

use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * İşletme şubesi.
 */
class Branch extends TenantModel
{
    use SoftDeletes;

    protected $table = 'branches';

    protected $fillable = [
        'code',
        'name',
        'phone',
        'email',
        'address',
        'city',
        'district',
        'is_active',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'branch_employee')->withPivot('is_primary');
    }
}
