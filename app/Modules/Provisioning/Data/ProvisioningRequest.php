<?php

namespace App\Modules\Provisioning\Data;

use App\Modules\Platform\Enums\BillingCycle;
use App\Modules\Platform\Enums\BusinessType;

/**
 * Yeni işletme kurulumu için gereken bilgiler. Süper admin formundan veya
 * doğrulanmış bir self-service kayıt talebinden oluşturulur.
 */
final readonly class ProvisioningRequest
{
    public function __construct(
        public string $legalName,
        public string $displayName,
        public string $subdomain,
        public BusinessType $businessType,
        public string $email,
        public string $phone,
        public string $ownerName,
        public string $ownerEmail,
        public ?string $planCode = null,
        public BillingCycle $billingCycle = BillingCycle::Monthly,
        public ?int $trialDays = null,
        public ?string $taxOffice = null,
        public ?string $taxNumber = null,
        public ?string $city = null,
        public ?string $district = null,
        public ?string $address = null,
        public ?int $registrationRequestId = null,
        public ?int $createdByAdminId = null,
    ) {}
}
