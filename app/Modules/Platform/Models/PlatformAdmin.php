<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Enums\PlatformAdminRole;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Süper admin hesabı. İşletme kullanıcılarından tamamen ayrı tablo ve oturum (admin guard).
 * İki adımlı doğrulama zorunludur.
 */
class PlatformAdmin extends Authenticatable
{
    protected $connection = 'master';

    protected $table = 'platform_admins';

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'allowed_ips',
        'is_active',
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
            'password' => 'hashed',
            'role' => PlatformAdminRole::class,
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'allowed_ips' => 'array',
            'is_active' => 'boolean',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    protected function setEmailAttribute(string $value): void
    {
        $this->attributes['email'] = mb_strtolower(trim($value));
    }

    public function hasConfirmedTwoFactor(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    /** IP kısıtı tanımlı değilse her IP'den, tanımlıysa yalnızca listedekilerden giriş yapılabilir. */
    public function allowsIp(?string $ip): bool
    {
        $allowed = $this->allowed_ips ?? [];

        return $allowed === [] || ($ip !== null && in_array($ip, $allowed, true));
    }
}
