<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Enums\BusinessType;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * İşletme (tenant). Kaydı master veritabanında, verisi kendi veritabanındadır.
 */
class Tenant extends MasterModel
{
    use HasPublicUuid;

    protected $table = 'tenants';

    protected $fillable = [
        'code',
        'subdomain',
        'legal_name',
        'display_name',
        'business_type',
        'tax_office',
        'tax_number',
        'email',
        'phone',
        'city',
        'district',
        'address',
        'timezone',
        'locale',
        'status',
        'status_changed_at',
        'registration_request_id',
        'created_by_admin_id',
        'activated_at',
        'suspended_at',
        'cancelled_at',
        'data_retention_until',
        'purged_at',
    ];

    protected function casts(): array
    {
        return [
            'business_type' => BusinessType::class,
            'status' => TenantStatus::class,
            'status_changed_at' => 'datetime',
            'activated_at' => 'datetime',
            'suspended_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'data_retention_until' => 'datetime',
            'purged_at' => 'datetime',
        ];
    }

    /** @return HasOne<TenantDatabaseConnection, $this> */
    public function databaseConnection(): HasOne
    {
        return $this->hasOne(TenantDatabaseConnection::class);
    }

    /** @return HasMany<TenantProvisioningStep, $this> */
    public function provisioningSteps(): HasMany
    {
        return $this->hasMany(TenantProvisioningStep::class)->orderBy('sequence');
    }

    /** @return HasMany<UserTenantMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(UserTenantMembership::class);
    }

    /** @return HasMany<Subscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /** @return BelongsTo<RegistrationRequest, $this> */
    public function registrationRequest(): BelongsTo
    {
        return $this->belongsTo(RegistrationRequest::class);
    }

    /** @return BelongsTo<PlatformAdmin, $this> */
    public function createdByAdmin(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'created_by_admin_id');
    }
}
