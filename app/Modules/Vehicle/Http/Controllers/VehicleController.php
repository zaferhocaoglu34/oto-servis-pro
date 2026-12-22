<?php

namespace App\Modules\Vehicle\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Customer\Http\CustomerInput;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Support\CustomerService;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vehicle\Enums\FuelType;
use App\Modules\Vehicle\Enums\Transmission;
use App\Modules\Vehicle\Http\VehicleInput;
use App\Modules\Vehicle\Models\Vehicle;
use App\Modules\Vehicle\Models\VehicleBrand;
use App\Modules\Vehicle\Support\PlateNumber;
use App\Modules\Vehicle\Support\VehicleSearch;
use App\Modules\Vehicle\Support\VehicleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Araç listesi, kartı, ekleme/düzenleme, sahiplik devri ve silme.
 */
class VehicleController extends Controller
{
    public function __construct(
        private readonly VehicleService $vehicles,
        private readonly VehicleSearch $search,
        private readonly CustomerService $customers,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:50'],
            'marka' => ['nullable', 'integer'],
        ]);

        $vehicles = $this->search->query((string) ($filters['q'] ?? ''))
            ->with(['customer:id,uuid,customer_no,display_name', 'brand:id,name', 'vehicleModel:id,name'])
            ->when($filters['marka'] ?? null, fn ($q, $brand) => $q->where('brand_id', $brand))
            ->orderBy('plate')
            ->paginate(25)
            ->withQueryString();

        return view('panel.vehicles.index', [
            'vehicles' => $vehicles,
            'filters' => $filters,
            'brands' => VehicleBrand::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(Request $request): View
    {
        $owner = $request->filled('musteri')
            ? Customer::query()->where('uuid', (string) $request->query('musteri'))->first()
            : null;

        return view('panel.vehicles.form', ['vehicle' => null, 'owner' => $owner] + $this->formOptions());
    }

    public function store(Request $request): RedirectResponse
    {
        $mode = $request->validate(['owner_mode' => ['required', Rule::in(['existing', 'new'])]])['owner_mode'];
        $owner = null;
        $newCustomer = null;

        if ($mode === 'existing') {
            $ownerId = (int) $request->validate(
                ['customer_id' => ['required', 'integer', Rule::exists('tenant.customers', 'id')->whereNull('deleted_at')]],
                ['customer_id.required' => 'Aracın sahibi olan müşteriyi seçin.'],
                ['customer_id' => 'müşteri'],
            )['customer_id'];
            $owner = Customer::query()->findOrFail($ownerId);
        } else {
            $newCustomer = CustomerInput::validate($request, 'new_customer.');
        }

        $data = VehicleInput::validate($request);
        $actor = $this->actor($request);

        if ($newCustomer !== null) {
            $this->customers->prepareNumbers();
        }

        try {
            $vehicle = DB::connection(TenantContext::CONNECTION)->transaction(function () use ($owner, $newCustomer, $data, $actor): Vehicle {
                // Hızlı müşteri: araçla aynı transaction'da açılır; araç kaydı başarısızsa müşteri de yazılmaz.
                $owner ??= $this->customers->create((array) $newCustomer, $actor);

                return $this->vehicles->create($owner, $data, $actor);
            });
        } catch (BusinessRuleViolation $e) {
            throw $e->toValidationException();
        }

        return redirect()->route('panel.vehicles.show', $vehicle)->with('status', "{$vehicle->plateForDisplay()} kaydedildi.");
    }

    public function show(Vehicle $vehicle): View
    {
        $vehicle->load([
            'customer', 'brand', 'vehicleModel',
            'ownerships' => fn ($q) => $q->with('customer')->orderByDesc('started_at')->orderByDesc('id'),
            'kmLogs' => fn ($q) => $q->with('recorder')->orderByDesc('recorded_at')->orderByDesc('id')->limit(20),
        ]);

        return view('panel.vehicles.show', ['vehicle' => $vehicle]);
    }

    public function edit(Vehicle $vehicle): View
    {
        $vehicle->load(['customer', 'vehicleModel']);

        return view('panel.vehicles.form', ['vehicle' => $vehicle, 'owner' => $vehicle->customer] + $this->formOptions());
    }

    public function update(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $data = VehicleInput::validate($request);

        try {
            $this->vehicles->update($vehicle, $data, $this->actor($request), $request->boolean('confirm_km_rollback'));
        } catch (BusinessRuleViolation $e) {
            throw $e->toValidationException();
        }

        return redirect()->route('panel.vehicles.show', $vehicle)->with('status', 'Araç bilgileri güncellendi.');
    }

    public function transfer(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer', Rule::exists('tenant.customers', 'id')->whereNull('deleted_at')],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['customer_id.required' => 'Yeni sahibi seçin.'], ['customer_id' => 'yeni sahip', 'note' => 'not']);

        $newOwner = Customer::query()->findOrFail((int) $data['customer_id']);

        try {
            $this->vehicles->transfer($vehicle, $newOwner, $data['note'] ?? null, $this->actor($request));
        } catch (BusinessRuleViolation $e) {
            throw $e->toValidationException();
        }

        return redirect()->route('panel.vehicles.show', $vehicle)->with('status', "Araç {$newOwner->display_name} adına devredildi.");
    }

    public function destroy(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $this->vehicles->delete($vehicle, $this->actor($request));

        return redirect()->route('panel.vehicles.index')->with('status', PlateNumber::format($vehicle->plate).' silindi.');
    }

    /** @return array<string, mixed> */
    private function formOptions(): array
    {
        $brands = VehicleBrand::query()->where('is_active', true)->with(['models' => fn ($q) => $q->where('is_active', true)->orderBy('name')])->orderBy('name')->get();

        return [
            'brands' => $brands,
            'modelsByBrand' => $brands->mapWithKeys(fn (VehicleBrand $b) => [$b->id => $b->models->pluck('name')->all()]),
            'fuelTypes' => FuelType::cases(),
            'transmissions' => Transmission::cases(),
        ];
    }

    private function actor(Request $request): Employee
    {
        /** @var Employee */
        return $request->attributes->get('employee');
    }
}
