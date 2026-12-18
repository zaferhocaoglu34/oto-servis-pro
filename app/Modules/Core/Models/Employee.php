<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Enums\EmployeeStatus;
use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Permission\Traits\HasRoles;

/**
 * İşletme personeli. Giriş yapabilen personel master users kaydına user_id ile bağlanır.
 */
class Employee extends TenantModel
{
    use HasRoles;
    use SoftDeletes;

    /** Roller ve izinler "web" korumasıyla (işletme paneli) tanımlanır. */
    protected string $guard_name = 'web';

    protected $table = 'employees';

    protected $fillable = [
        'user_id',
        'first_name',
        'last_name',
        'phone',
        'email',
        'title',
        'is_technician',
        'can_login',
        'hourly_cost',
        'status',
        'hired_at',
        'left_at',
    ];

    protected function casts(): array
    {
        return [
            'is_technician' => 'boolean',
            'can_login' => 'boolean',
            'hourly_cost' => 'decimal:2',
            'status' => EmployeeStatus::class,
            'hired_at' => 'date',
            'left_at' => 'date',
        ];
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'branch_employee')->withPivot('is_primary');
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }
}
