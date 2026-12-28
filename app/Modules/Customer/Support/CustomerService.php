<?php

namespace App\Modules\Customer\Support;

use App\Modules\Accounting\Support\CurrentAccountService;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\DocumentNumbers;
use App\Modules\Customer\Enums\CustomerType;
use App\Modules\Customer\Models\Customer;
use App\Modules\Service\Support\ServiceTracking;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Müşteri kartının tek giriş kapısı. Müşteri ve cari hesabı aynı transaction'da açılır.
 * İşlem günlüğüne kişisel veri değerleri değil, değişen alanların adları yazılır (KVKK: anonimleştirmede
 * günlükte iz kalmaz).
 */
class CustomerService
{
    /** Formdan gelen ve doğrudan karta yazılan alanlar. */
    private const PLAIN_FIELDS = [
        'first_name', 'last_name', 'company_name', 'tax_number', 'tax_office', 'email',
        'address', 'city', 'district', 'notes', 'preferred_branch_id',
    ];

    public function __construct(
        private readonly DocumentNumbers $numbers,
        private readonly CurrentAccountService $accounts,
        private readonly ActivityLogger $activity,
        private readonly ServiceTracking $tracking,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Doğrulanmış form verisi (telefon E.164, TCKN yalın rakam).
     */
    public function create(array $data, ?Employee $actor = null): Customer
    {
        $this->prepareNumbers();

        return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($data, $actor): Customer {
            $customer = new Customer;
            $customer->uuid = (string) Str::uuid7();
            $customer->customer_no = $this->numbers->next('customer');
            $customer->created_by = $actor?->id;
            $this->fill($customer, $data, $actor);
            $customer->save();

            $account = $this->accounts->openForCustomer($customer);

            $this->activity->log('customer.created', $customer, null, [
                'customer_no' => $customer->customer_no,
                'type' => $customer->type->value,
                'current_account' => $account->code,
            ], $actor);

            return $customer;
        });
    }

    /** Müşteri ve cari sayaçlarını hazırlar; dış transaction açan çağıranlar (hızlı müşteri) önce bunu çağırır. */
    public function prepareNumbers(): void
    {
        if (DB::connection(TenantContext::CONNECTION)->transactionLevel() === 0) {
            $this->numbers->prepare('customer', 'current_account');
        }
    }

    /** @param  array<string, mixed>  $data */
    public function update(Customer $customer, array $data, ?Employee $actor = null): Customer
    {
        if ($customer->isAnonymized()) {
            throw new BusinessRuleViolation('Anonimleştirilmiş müşteri düzenlenemez.');
        }

        return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($customer, $data, $actor): Customer {
            $this->fill($customer, $data, $actor);
            $changed = array_keys($customer->getDirty());
            $customer->save();
            $this->accounts->syncCustomer($customer);

            if ($changed !== []) {
                $this->activity->log('customer.updated', $customer, null, ['fields' => array_values(array_diff($changed, ['updated_by', 'updated_at']))], $actor);
            }

            return $customer;
        });
    }

    public function delete(Customer $customer, ?Employee $actor = null): void
    {
        DB::connection(TenantContext::CONNECTION)->transaction(function () use ($customer, $actor): void {
            $locked = Customer::query()->lockForUpdate()->findOrFail($customer->id);

            if ($locked->vehicles()->exists()) {
                throw new BusinessRuleViolation('Aracı olan müşteri silinemez. Önce araçları başka müşteriye devredin veya silin; kişisel veriler için "KVKK anonimleştirme" kullanın.', 'customer');
            }

            if (! $this->accounts->canClose($locked)) {
                throw new BusinessRuleViolation('Cari hesabında hareket olan müşteri silinemez; "KVKK anonimleştirme" kullanın.', 'customer');
            }

            $locked->updated_by = $actor?->id;
            $locked->save();
            $locked->delete();
            $this->accounts->syncCustomer($locked);
            $this->activity->log('customer.deleted', $locked, null, ['customer_no' => $locked->customer_no], $actor);
        });
    }

    /**
     * KVKK silme talebi: kişisel veriler geri alınamaz şekilde silinir; müşteri no, cari hesap,
     * araçlar ve servis geçmişi mali kayıt olarak kalır. Müşterinin takip bağlantıları kapanır.
     */
    public function anonymize(Customer $customer, ?Employee $actor = null): void
    {
        DB::connection(TenantContext::CONNECTION)->transaction(function () use ($customer, $actor): void {
            $locked = Customer::query()->lockForUpdate()->findOrFail($customer->id);

            if ($this->accounts->hasBalance($locked)) {
                throw new BusinessRuleViolation('Cari bakiyesi sıfır olmayan müşteri anonimleştirilemez. Önce borcu tahsil edin veya alacağı iade edin.', 'confirm_no');
            }

            $locked->forceFill([
                'first_name' => null,
                'last_name' => null,
                'company_name' => null,
                'display_name' => 'Anonim müşteri '.$locked->customer_no,
                'national_id' => null,
                'national_id_hash' => null,
                'tax_number' => null,
                'tax_office' => null,
                'phone' => null,
                'phone_secondary' => null,
                'email' => null,
                'address' => null,
                'city' => null,
                'district' => null,
                'notes' => null,
                'kvkk_consent_at' => null,
                'notification_consent' => false,
                'marketing_consent' => false,
                'marketing_consent_at' => null,
                'updated_by' => $actor?->id,
            ])->save();

            $this->accounts->syncCustomer($locked);
            $this->tracking->revokeForCustomer($locked->id, $actor);
            $this->activity->log('customer.anonymized', $locked, null, ['customer_no' => $locked->customer_no], $actor);
        });
    }

    /**
     * Aynı telefonla kayıtlı diğer müşteriler (uyarı için; kayıt engellenmez).
     *
     * @return Collection<int, Customer>
     */
    public function phoneMatches(?string $phone, ?int $exceptId = null): Collection
    {
        if ($phone === null) {
            return new Collection;
        }

        return Customer::query()
            ->where(fn ($q) => $q->where('phone', $phone)->orWhere('phone_secondary', $phone))
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->limit(5)
            ->get(['id', 'uuid', 'customer_no', 'display_name']);
    }

    /** @param  array<string, mixed>  $data */
    private function fill(Customer $customer, array $data, ?Employee $actor): void
    {
        $type = $data['type'] instanceof CustomerType ? $data['type'] : CustomerType::from((string) $data['type']);

        foreach (self::PLAIN_FIELDS as $field) {
            $value = $data[$field] ?? null;
            $customer->{$field} = is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;
        }

        if ($type === CustomerType::Individual) {
            $customer->company_name = null;
            $customer->tax_number = null;
            $customer->tax_office = null;
            $customer->display_name = trim($customer->first_name.' '.$customer->last_name);

            if (array_key_exists('national_id', $data)) {
                $nationalId = $data['national_id'] ? (string) $data['national_id'] : null;

                // Şifreli alan her atamada yeni şifre metni üretir; değer aynıysa dokunulmaz.
                if ($customer->national_id !== $nationalId) {
                    $customer->national_id = $nationalId;
                    $customer->national_id_hash = $nationalId === null ? null : NationalId::hash($nationalId);
                }
            }
        } else {
            $customer->first_name = null;
            $customer->last_name = null;

            if ($customer->national_id_hash !== null) {
                $customer->national_id = null;
                $customer->national_id_hash = null;
            }
            $customer->display_name = (string) $customer->company_name;
        }

        $customer->type = $type;
        $customer->phone = $data['phone'] ?? null;
        $customer->phone_secondary = $data['phone_secondary'] ?? null;
        $customer->notification_consent = (bool) ($data['notification_consent'] ?? false);

        $marketing = (bool) ($data['marketing_consent'] ?? false);
        if ($marketing && ! $customer->marketing_consent) {
            $customer->marketing_consent_at = now();
        } elseif (! $marketing) {
            $customer->marketing_consent_at = null;
        }
        $customer->marketing_consent = $marketing;

        if (($data['kvkk_consent'] ?? false) && $customer->kvkk_consent_at === null) {
            $customer->kvkk_consent_at = now();
        }

        $customer->updated_by = $actor?->id;
    }
}
