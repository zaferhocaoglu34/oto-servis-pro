<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Enums\MembershipStatus;
use App\Modules\Platform\Enums\UserStatus;
use App\Modules\Platform\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * İşletme kullanıcısının giriş kimliği (master). Bir kişi birden çok işletmede
 * çalışabilir; hangi işletmeye erişebildiği user_tenant_memberships tablosundadır.
 */
class User extends Authenticatable
{
    use HasApiTokens;
    use HasPublicUuid;
    use Notifiable;
    use SoftDeletes;

    protected $connection = 'master';

    protected $table = 'users';

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'locale',
        'status',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'status' => UserStatus::class,
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    protected function setEmailAttribute(string $value): void
    {
        $this->attributes['email'] = mb_strtolower(trim($value));
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(UserTenantMembership::class);
    }

    /** Kullanıcının verilen işletmede aktif üyeliği var mı? Her işletme isteğinde kontrol edilir. */
    public function hasActiveMembershipIn(Tenant $tenant): bool
    {
        return $this->memberships()
            ->where('tenant_id', $tenant->getKey())
            ->where('status', MembershipStatus::Active)
            ->exists();
    }
}
