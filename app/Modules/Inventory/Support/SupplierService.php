<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\DocumentNumbers;
use App\Modules\Inventory\Models\PurchaseInvoice;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** Tedarikçi kartı (TD-00001). Tedarikçi carisi Aşama 8'de açılır. */
class SupplierService
{
    private const FIELDS = ['company_name', 'tax_number', 'tax_office', 'phone', 'email', 'address', 'contact_person', 'notes'];

    public function __construct(
        private readonly DocumentNumbers $numbers,
        private readonly ActivityLogger $activity,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function create(array $data, Employee $actor): Supplier
    {
        $this->numbers->prepare('supplier');

        return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($data, $actor): Supplier {
            $supplier = new Supplier($this->attributes($data));
            $supplier->forceFill(['supplier_no' => $this->numbers->next('supplier'), 'created_by' => $actor->id, 'updated_by' => $actor->id])->save();
            $this->activity->log('stock.supplier_created', $supplier, null, ['supplier_no' => $supplier->supplier_no, 'company_name' => $supplier->company_name], $actor);

            return $supplier;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(Supplier $supplier, array $data, Employee $actor): void
    {
        $supplier->fill($this->attributes($data));
        $supplier->updated_by = $actor->id;
        $changed = array_values(array_diff(array_keys($supplier->getDirty()), ['updated_by']));
        $supplier->save();

        if ($changed !== []) {
            $this->activity->log('stock.supplier_updated', $supplier, null, ['fields' => $changed], $actor);
        }
    }

    public function delete(Supplier $supplier, Employee $actor): void
    {
        if (PurchaseInvoice::query()->where('supplier_id', $supplier->id)->exists()) {
            throw new BusinessRuleViolation('Alış faturası olan tedarikçi silinemez.');
        }

        $supplier->delete();
        $this->activity->log('stock.supplier_deleted', $supplier, ['supplier_no' => $supplier->supplier_no], null, $actor);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string|null>
     */
    private function attributes(array $data): array
    {
        $out = [];
        foreach (self::FIELDS as $field) {
            $value = trim((string) ($data[$field] ?? ''));
            $out[$field] = $value === '' ? null : $value;
        }

        return $out;
    }
}
