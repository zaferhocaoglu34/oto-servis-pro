<?php

namespace App\Modules\Vehicle\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Vehicle\Models\VehicleBrand;
use App\Modules\Vehicle\Models\VehicleModel;
use App\Modules\Vehicle\Support\VehicleCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Tanımlar → Araç marka ve modelleri.
 */
class VehicleBrandController extends Controller
{
    public function __construct(private readonly VehicleCatalog $catalog) {}

    public function index(): View
    {
        return view('panel.vehicle-brands.index', [
            'brands' => VehicleBrand::query()->with(['models' => fn ($q) => $q->orderBy('name')])->orderByDesc('is_active')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $name = (string) $request->validate(['name' => ['required', 'string', 'max:100']], [], ['name' => 'marka'])['name'];

        try {
            $brand = $this->catalog->addBrand($name, $this->actor($request));
        } catch (BusinessRuleViolation $e) {
            throw $e->toValidationException();
        }

        return back()->with('status', "{$brand->name} markası eklendi.");
    }

    public function toggle(Request $request, VehicleBrand $brand): RedirectResponse
    {
        $this->catalog->setBrandActive($brand, ! $brand->is_active, $this->actor($request));

        return back()->with('status', "{$brand->name} ".($brand->is_active ? 'yeniden kullanıma açıldı.' : 'pasifleştirildi; yeni araçlarda seçilemez.'));
    }

    public function storeModel(Request $request, VehicleBrand $brand): RedirectResponse
    {
        $name = (string) $request->validate(['model_name' => ['required', 'string', 'max:100']], [], ['model_name' => 'model'])['model_name'];
        $model = $this->catalog->resolveModel($brand->id, $name, $this->actor($request));

        return back()->with('status', "{$brand->name} {$model?->name} modeli listede.");
    }

    public function toggleModel(Request $request, VehicleBrand $brand, VehicleModel $model): RedirectResponse
    {
        abort_unless($model->brand_id === $brand->id, 404);
        $this->catalog->setModelActive($model, ! $model->is_active, $this->actor($request));

        return back()->with('status', "{$brand->name} {$model->name} ".($model->is_active ? 'yeniden kullanıma açıldı.' : 'pasifleştirildi.'));
    }

    private function actor(Request $request): Employee
    {
        /** @var Employee */
        return $request->attributes->get('employee');
    }
}
