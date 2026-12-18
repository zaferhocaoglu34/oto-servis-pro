<?php

namespace App\Modules\Provisioning\Http\Requests;

use App\Modules\Platform\Enums\BillingCycle;
use App\Modules\Platform\Enums\BusinessType;
use App\Modules\Platform\Models\PlatformAdmin;
use App\Modules\Provisioning\Data\ProvisioningRequest;
use App\Modules\Provisioning\Support\SubdomainRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Süper adminin yeni işletme formu.
 */
class StoreTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin') instanceof PlatformAdmin;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'subdomain' => SubdomainRules::normalize($this->input('subdomain')),
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'owner_email' => mb_strtolower(trim((string) $this->input('owner_email'))),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'legal_name' => ['required', 'string', 'max:255'],
            'display_name' => ['required', 'string', 'max:150'],
            'business_type' => ['required', Rule::enum(BusinessType::class)],
            'subdomain' => SubdomainRules::rules(),
            'email' => ['required', 'email', 'max:191'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ()-]{10,20}$/'],
            'tax_office' => ['nullable', 'string', 'max:100'],
            'tax_number' => ['nullable', 'string', 'regex:/^\d{10,11}$/'],
            'city' => ['nullable', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:500'],
            'owner_name' => ['required', 'string', 'max:150'],
            'owner_email' => ['required', 'email', 'max:191'],
            'plan_code' => ['required', Rule::exists('master.subscription_plans', 'code')->where('is_active', true)],
            'billing_cycle' => ['required', Rule::enum(BillingCycle::class)],
            'trial_days' => ['nullable', 'integer', 'between:0,90'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return SubdomainRules::messages() + [
            'phone.regex' => 'Telefon numarası geçersiz.',
            'tax_number.regex' => 'Vergi/T.C. kimlik numarası 10 veya 11 haneli olmalıdır.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'legal_name' => 'ticari unvan',
            'display_name' => 'görünen ad',
            'business_type' => 'işletme türü',
            'subdomain' => 'alt alan adı',
            'email' => 'işletme e-postası',
            'phone' => 'telefon',
            'tax_office' => 'vergi dairesi',
            'tax_number' => 'vergi numarası',
            'owner_name' => 'sahip adı',
            'owner_email' => 'sahip e-postası',
            'plan_code' => 'paket',
            'billing_cycle' => 'faturalama dönemi',
            'trial_days' => 'deneme süresi',
        ];
    }

    public function toProvisioningRequest(PlatformAdmin $admin): ProvisioningRequest
    {
        $data = $this->validated();

        return new ProvisioningRequest(
            legalName: $data['legal_name'],
            displayName: $data['display_name'],
            subdomain: $data['subdomain'],
            businessType: BusinessType::from($data['business_type']),
            email: $data['email'],
            phone: $data['phone'],
            ownerName: $data['owner_name'],
            ownerEmail: $data['owner_email'],
            planCode: $data['plan_code'],
            billingCycle: BillingCycle::from($data['billing_cycle']),
            trialDays: isset($data['trial_days']) ? (int) $data['trial_days'] : null,
            taxOffice: $data['tax_office'] ?? null,
            taxNumber: $data['tax_number'] ?? null,
            city: $data['city'] ?? null,
            district: $data['district'] ?? null,
            address: $data['address'] ?? null,
            createdByAdminId: (int) $admin->getKey(),
        );
    }
}
