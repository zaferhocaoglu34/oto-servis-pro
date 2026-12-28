<?php

namespace App\Modules\Service\Support;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\Decimal;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Inventory\Support\Quantity;
use App\Modules\Service\Models\LaborCategory;
use App\Modules\Service\Models\LaborDefinition;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * İşçilik kategorileri ve tanımları. Fiyat iş başınadır; KDV boş bırakılırsa işletmenin varsayılan oranıdır.
 */
class LaborCatalog
{
    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly TenantSettings $settings,
    ) {}

    public function addCategory(string $name, Employee $actor): LaborCategory
    {
        try {
            $category = LaborCategory::query()->create([
                'name' => $name,
                'sort_order' => (int) LaborCategory::query()->max('sort_order') + 1,
                'is_active' => true,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new BusinessRuleViolation('Bu adda bir kategori zaten var.', 'category_name');
        }

        $this->activity->log('labor.category_created', $category, null, ['name' => $name], $actor);

        return $category;
    }

    /** @param  array{code: string, name: string, category_id?: int|null, standard_hours?: string|null, unit_price?: string|null, price_includes_vat?: mixed, vat_rate?: string|null}  $data */
    public function addDefinition(array $data, Employee $actor): LaborDefinition
    {
        $price = $this->price($data, '0', true, (string) $this->settings->get(ServiceLines::DEFAULT_VAT_SETTING, 20));
        $code = mb_strtoupper(trim($data['code']), 'UTF-8');

        if (LaborDefinition::withTrashed()->where('code', $code)->exists()) {
            throw new BusinessRuleViolation('Bu kod başka bir işçilikte kullanılıyor.', 'code');
        }

        try {
            $definition = LaborDefinition::query()->create([
                'code' => $code,
                'name' => trim($data['name']),
                'category_id' => $data['category_id'] ?? null,
                'standard_hours' => $data['standard_hours'] ?? null,
                'is_active' => true,
            ] + $price);
        } catch (UniqueConstraintViolationException) {
            throw new BusinessRuleViolation('Bu kod başka bir işçilikte kullanılıyor.', 'code');
        }

        $this->activity->log('labor.definition_created', $definition, null, ['code' => $code], $actor);

        return $definition;
    }

    /** @param  array{name: string, category_id?: int|null, standard_hours?: string|null, unit_price?: string|null, price_includes_vat?: mixed, vat_rate?: string|null}  $data */
    public function updateDefinition(LaborDefinition $definition, array $data, Employee $actor): void
    {
        $definition->fill([
            'name' => trim($data['name']),
            'category_id' => $data['category_id'] ?? null,
            'standard_hours' => $data['standard_hours'] ?? null,
        ] + $this->price($data, (string) $definition->unit_price, $definition->price_includes_vat, (string) $definition->vat_rate));
        $oldPrice = (string) $definition->getOriginal('unit_price');
        $changed = array_keys($definition->getDirty());
        $definition->save();

        if ($changed !== []) {
            $this->activity->log('labor.definition_updated', $definition, ['unit_price' => $oldPrice], ['fields' => $changed, 'unit_price' => (string) $definition->unit_price], $actor);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{unit_price: string, price_includes_vat: bool, vat_rate: string}
     */
    private function price(array $data, string $price, bool $includesVat, string $vatRate): array
    {
        $given = fn (string $key): bool => trim((string) ($data[$key] ?? '')) !== '';
        $vat = $given('vat_rate') ? Quantity::money($data['vat_rate'], 'vat_rate') : $vatRate;

        if (Decimal::cmp($vat, '100') > 0) {
            throw new BusinessRuleViolation("KDV oranı 100'den büyük olamaz.", 'vat_rate');
        }

        return [
            'unit_price' => $given('unit_price') ? Quantity::money($data['unit_price'], 'unit_price') : $price,
            'price_includes_vat' => isset($data['price_includes_vat']) ? (bool) $data['price_includes_vat'] : $includesVat,
            'vat_rate' => $vat,
        ];
    }

    public function setActive(LaborDefinition $definition, bool $active, Employee $actor): void
    {
        $definition->forceFill(['is_active' => $active])->save();
        $this->activity->log($active ? 'labor.definition_activated' : 'labor.definition_deactivated', $definition, null, null, $actor);
    }
}
