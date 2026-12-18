<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Support\PermissionCatalog;
use App\Modules\Core\Support\StaffService;
use App\Modules\Platform\Exceptions\PlanLimitReached;
use App\Modules\Platform\Models\UserTenantMembership;
use App\Modules\Platform\Support\PlanLimits;
use App\Modules\Tenancy\Http\Middleware\IdentifyTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use LogicException;

/**
 * Personel yönetimi: liste, davet, rol ve şube ataması, giriş izni, pasifleştirme.
 */
class EmployeeController extends Controller
{
    public function __construct(
        private readonly StaffService $staff,
        private readonly PlanLimits $limits,
    ) {}

    public function index(Request $request): View
    {
        $tenant = IdentifyTenant::tenant($request);
        $employees = Employee::query()->with(['roles', 'branches'])->orderBy('status')->orderBy('first_name')->get();
        $memberships = UserTenantMembership::query()->where('tenant_id', $tenant->id)
            ->whereIn('user_id', $employees->pluck('user_id')->filter())->get()->keyBy('user_id');

        return view('panel.staff.index', [
            'employees' => $employees,
            'memberships' => $memberships,
            'userLimit' => $this->limits->limit($tenant, 'users.max'),
            'userCount' => $this->limits->userCount($tenant),
        ]);
    }

    public function create(): View
    {
        return view('panel.staff.form', ['employee' => null] + $this->formOptions());
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules(creating: true), [], $this->attributeNames());

        try {
            $employee = $this->staff->invite(IdentifyTenant::tenant($request), $data, $this->actor($request));
        } catch (PlanLimitReached|LogicException $e) {
            return back()->withInput()->withErrors(['email' => $e->getMessage()]);
        }

        return redirect()->route('panel.staff.index')->with('status', "{$employee->fullName()} davet edildi.");
    }

    public function edit(Employee $employee): View
    {
        $employee->load(['roles', 'branches']);

        return view('panel.staff.form', ['employee' => $employee] + $this->formOptions());
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $data = $request->validate($this->rules(creating: false), [], $this->attributeNames());
        $data['can_login'] = $request->boolean('can_login');
        $data['is_technician'] = $request->boolean('is_technician');

        try {
            $this->staff->update($employee, $data, $this->actor($request));
        } catch (LogicException $e) {
            return back()->withInput()->withErrors(['roles' => $e->getMessage()]);
        }

        return redirect()->route('panel.staff.index')->with('status', 'Personel bilgileri güncellendi.');
    }

    public function resendInvitation(Request $request, Employee $employee): RedirectResponse
    {
        try {
            $this->staff->resendInvitation(IdentifyTenant::tenant($request), $employee, $this->actor($request));
        } catch (LogicException $e) {
            return back()->withErrors(['staff' => $e->getMessage()]);
        }

        return back()->with('status', 'Davet yeniden gönderildi.');
    }

    public function deactivate(Request $request, Employee $employee): RedirectResponse
    {
        try {
            $this->staff->deactivate(IdentifyTenant::tenant($request), $employee, $this->actor($request));
        } catch (LogicException $e) {
            return back()->withErrors(['staff' => $e->getMessage()]);
        }

        return back()->with('status', "{$employee->fullName()} pasifleştirildi.");
    }

    /** @return array<string, mixed> */
    private function rules(bool $creating): array
    {
        $assignable = Role::query()->where('name', '!=', PermissionCatalog::OWNER_ROLE)->pluck('name')->all();

        return array_filter([
            'first_name' => $creating ? ['required', 'string', 'max:100'] : null,
            'last_name' => $creating ? ['required', 'string', 'max:100'] : null,
            'email' => $creating ? ['required', 'email', 'max:191'] : null,
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ()-]{10,20}$/'],
            'title' => ['nullable', 'string', 'max:100'],
            'is_technician' => ['nullable', 'boolean'],
            'can_login' => ['nullable', 'boolean'],
            'roles' => [$creating ? 'required' : 'nullable', 'array'],
            'roles.*' => ['string', Rule::in($assignable)],
            'branches' => ['required', 'array', 'min:1'],
            'branches.*' => ['integer', Rule::exists('tenant.branches', 'id')->where('is_active', true)->whereNull('deleted_at')],
        ]);
    }

    /** @return array<string, string> */
    private function attributeNames(): array
    {
        return ['first_name' => 'ad', 'last_name' => 'soyad', 'email' => 'e-posta', 'phone' => 'telefon', 'title' => 'unvan', 'roles' => 'rol', 'branches' => 'şube'];
    }

    /** @return array<string, mixed> */
    private function formOptions(): array
    {
        return [
            'roles' => Role::query()->where('name', '!=', PermissionCatalog::OWNER_ROLE)->orderByDesc('is_system')->orderBy('label')->get(),
            'branches' => Branch::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(),
        ];
    }

    private function actor(Request $request): Employee
    {
        /** @var Employee */
        return $request->attributes->get('employee');
    }
}
