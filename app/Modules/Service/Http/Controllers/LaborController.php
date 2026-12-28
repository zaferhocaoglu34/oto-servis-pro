<?php

namespace App\Modules\Service\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Service\Models\LaborCategory;
use App\Modules\Service\Models\LaborDefinition;
use App\Modules\Service\Support\LaborCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** İşçilik kategorileri ve tanımları (Tanımlar menüsü, servis.yonet). */
class LaborController extends Controller
{
    public function __construct(private readonly LaborCatalog $catalog) {}

    public function index(): View
    {
        return view('panel.labor.index', [
            'categories' => LaborCategory::query()->orderBy('sort_order')->orderBy('name')->get(),
            'definitions' => LaborDefinition::query()->with('category')->orderBy('code')->get(),
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $name = trim((string) $request->validate(['category_name' => ['required', 'string', 'max:100']], [], ['category_name' => 'kategori adı'])['category_name']);

        return $this->run(fn () => $this->catalog->addCategory($name, $this->actor($request)), 'Kategori eklendi.');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[\pL\pN._-]+$/u'],
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', Rule::exists('tenant.labor_categories', 'id')],
            'standard_hours' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'unit_price' => ['nullable', 'string', 'max:20'],
            'price_includes_vat' => ['nullable', 'boolean'],
            'vat_rate' => ['nullable', 'string', 'max:6'],
        ], ['code.regex' => 'Kod yalnız harf, rakam, nokta, tire ve alt çizgi içerebilir.'], ['code' => 'kod', 'name' => 'ad', 'standard_hours' => 'standart süre']);

        return $this->run(fn () => $this->catalog->addDefinition($data, $this->actor($request)), 'İşçilik eklendi.');
    }

    public function update(Request $request, LaborDefinition $definition): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', Rule::exists('tenant.labor_categories', 'id')],
            'standard_hours' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'unit_price' => ['nullable', 'string', 'max:20'],
            'price_includes_vat' => ['nullable', 'boolean'],
            'vat_rate' => ['nullable', 'string', 'max:6'],
        ], [], ['name' => 'ad', 'standard_hours' => 'standart süre']);

        return $this->run(fn () => $this->catalog->updateDefinition($definition, $data, $this->actor($request)), 'İşçilik güncellendi.');
    }

    public function toggle(Request $request, LaborDefinition $definition): RedirectResponse
    {
        return $this->run(fn () => $this->catalog->setActive($definition, ! $definition->is_active, $this->actor($request)), $definition->is_active ? 'İşçilik pasifleştirildi.' : 'İşçilik etkinleştirildi.');
    }

    private function run(callable $action, string $message): RedirectResponse
    {
        try {
            $action();
        } catch (BusinessRuleViolation $e) {
            return back()->withInput()->withErrors([$e->field => $e->getMessage()]);
        }

        return back()->with('status', $message);
    }

    private function actor(Request $request): Employee
    {
        /** @var Employee */
        return $request->attributes->get('employee');
    }
}
