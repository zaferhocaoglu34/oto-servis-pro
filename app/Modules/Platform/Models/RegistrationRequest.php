<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Enums\BillingCycle;
use App\Modules\Platform\Enums\BusinessType;
use App\Modules\Platform\Enums\RegistrationStatus;
use App\Modules\Platform\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Self-service işletme kayıt talebi.
 */
class RegistrationRequest extends MasterModel
{
    use HasPublicUuid;

    protected $table = 'registration_requests';

    protected $fillable = [
        'business_name',
        'business_type',
        'contact_name',
        'email',
        'phone',
        'city',
        'requested_subdomain',
        'plan_id',
        'billing_cycle',
        'email_code_hash',
        'email_code_expires_at',
        'verification_attempts',
        'phone_code_hash',
        'email_verified_at',
        'phone_verified_at',
        'terms_accepted_at',
        'kvkk_acknowledged_at',
        'status',
        'tenant_id',
        'ip_address',
        'user_agent',
        'expires_at',
    ];

    protected $hidden = [
        'email_code_hash',
        'phone_code_hash',
    ];

    protected function casts(): array
    {
        return [
            'business_type' => BusinessType::class,
            'billing_cycle' => BillingCycle::class,
            'status' => RegistrationStatus::class,
            'email_code_expires_at' => 'datetime',
            'verification_attempts' => 'integer',
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'kvkk_acknowledged_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }
}
