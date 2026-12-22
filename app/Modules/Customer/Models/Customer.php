<?php

namespace App\Modules\Customer\Models;

use App\Modules\Accounting\Models\CurrentAccount;
use App\Modules\Core\Models\Branch;
use App\Modules\Customer\Enums\CustomerType;
use App\Modules\Customer\Support\NationalId;
use App\Modules\Customer\Support\PhoneNumber;
use App\Modules\Tenancy\Models\TenantModel;
use App\Modules\Vehicle\Models\Vehicle;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Müşteri kartı. Tüm şubelerde ortaktır. TCKN şifreli saklanır; arama national_id_hash üzerinden yapılır.
 * Kayıtlar yalnızca CustomerService üzerinden değişir.
 *
 * @property CustomerType $type
 */
class Customer extends TenantModel
{
    use SoftDeletes;

    protected $table = 'customers';

    protected $fillable = [
        'type',
        'first_name',
        'last_name',
        'company_name',
        'tax_number',
        'tax_office',
        'phone',
        'phone_secondary',
        'email',
        'address',
        'city',
        'district',
        'notes',
        'notification_consent',
        'marketing_consent',
        'preferred_branch_id',
    ];

    protected $hidden = ['national_id', 'national_id_hash'];

    protected function casts(): array
    {
        return [
            'type' => CustomerType::class,
            'national_id' => 'encrypted',
            'notification_consent' => 'boolean',
            'marketing_consent' => 'boolean',
            'kvkk_consent_at' => 'datetime',
            'marketing_consent_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return HasMany<Vehicle, $this> */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    /** @return HasOne<CurrentAccount, $this> */
    public function currentAccount(): HasOne
    {
        return $this->hasOne(CurrentAccount::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function preferredBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'preferred_branch_id');
    }

    public function isAnonymized(): bool
    {
        return $this->phone === null && $this->first_name === null && $this->company_name === null;
    }

    public function phoneForDisplay(): string
    {
        return PhoneNumber::format($this->phone);
    }

    public function maskedNationalId(): string
    {
        return NationalId::mask($this->national_id);
    }
}
