<?php

namespace App\Modules\Service\Support;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Service\Models\LaborCategory;
use App\Modules\Service\Models\LaborDefinition;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * İşçilik kategorileri ve tanımları. Fiyat ve KDV ekranı Aşama 8'de; bu aşamada fiyat 0 ve
 * KDV işletmenin varsayılan oranıdır.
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

    /** @param  array{code: string, name: string, category_id?: int|null, standard_hours?: string|null}  $data */
    public function addDefinition(array $data, Employee $actor): LaborDefinition
    {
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
                'unit_price' => '0',
                'price_includes_vat' => true,
                'vat_rate' => (string) $this->settings->get(ServiceLines::DEFAULT_VAT_SETTING, 20),
                'is_active' => true,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new BusinessRuleViolation('Bu kod başka bir işçilikte kullanılıyor.', 'code');
        }

        $this->activity->log('labor.definition_created', $definition, null, ['code' => $code], $actor);

        return $definition;
    }

    /** @param  array{name: string, category_id?: int|null, standard_hours?: string|null}  $data */
    public function updateDefinition(LaborDefinition $definition, array $data, Employee $actor): void
    {
        $definition->fill([
            'name' => trim($data['name']),
            'category_id' => $data['category_id'] ?? null,
            'standard_hours' => $data['standard_hours'] ?? null,
        ]);
        $changed = array_keys($definition->getDirty());
        $definition->save();

        if ($changed !== []) {
            $this->activity->log('labor.definition_updated', $definition, null, ['fields' => $changed], $actor);
        }
    }

    public function setActive(LaborDefinition $definition, bool $active, Employee $actor): void
    {
        $definition->forceFill(['is_active' => $active])->save();
        $this->activity->log($active ? 'labor.definition_activated' : 'labor.definition_deactivated', $definition, null, null, $actor);
    }
}
