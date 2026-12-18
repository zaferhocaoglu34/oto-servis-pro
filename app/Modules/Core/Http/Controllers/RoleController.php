<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\PermissionCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Roller: hazır (sistem) roller salt okunur; işletme kendi rollerini oluşturup izinlerini seçer.
 */
class RoleController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function index(): View
    {
        return view('panel.roles.index', [
            'roles' => Role::query()->withCount('permissions')->orderByDesc('is_system')->orderBy('label')->get(),
            'employeeCounts' => DB::connection('tenant')->table('model_has_roles')
                ->where('model_type', (new Employee)->getMorphClass())
                ->selectRaw('role_id, COUNT(*) AS total')->groupBy('role_id')->pluck('total', 'role_id'),
        ]);
    }

    public function create(): View
    {
        return view('panel.roles.form', ['role' => null, 'groups' => $this->permissionGroups(), 'selected' => []]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $name = 'ozel_'.Str::slug($data['label'], '_');

        if (Role::query()->where('name', $name)->exists()) {
            return back()->withInput()->withErrors(['label' => 'Bu adla bir rol zaten var.']);
        }

        $role = Role::query()->create(['name' => $name, 'label' => $data['label'], 'guard_name' => PermissionCatalog::GUARD, 'is_system' => false]);
        $role->syncPermissions($data['permissions']);

        $this->activity->log('role.created', $role, null, ['label' => $role->label, 'permissions' => $data['permissions']]);

        return redirect()->route('panel.roles.index')->with('status', "{$role->label} rolü oluşturuldu.");
    }

    public function edit(Role $role): View
    {
        return view('panel.roles.form', [
            'role' => $role,
            'groups' => $this->permissionGroups(),
            'selected' => $role->permissions()->pluck('name')->all(),
        ]);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        abort_if($role->is_system, 403, 'Hazır roller değiştirilemez; kendi rolünüzü oluşturun.');

        $data = $this->validated($request);
        $old = ['label' => $role->label, 'permissions' => $role->permissions()->pluck('name')->sort()->values()->all()];

        $role->forceFill(['label' => $data['label']])->save();
        $role->syncPermissions($data['permissions']);

        $this->activity->log('role.updated', $role, $old, ['label' => $data['label'], 'permissions' => collect($data['permissions'])->sort()->values()->all()]);

        return redirect()->route('panel.roles.index')->with('status', "{$role->label} rolü güncellendi.");
    }

    public function destroy(Role $role): RedirectResponse
    {
        abort_if($role->is_system, 403, 'Hazır roller silinemez.');

        $assigned = DB::connection('tenant')->table('model_has_roles')->where('role_id', $role->id)->exists();

        if ($assigned) {
            return back()->withErrors(['role' => 'Bu role atanmış personel var; önce rollerini değiştirin.']);
        }

        $this->activity->log('role.deleted', $role, ['label' => $role->label]);
        $role->delete();

        return redirect()->route('panel.roles.index')->with('status', 'Rol silindi.');
    }

    /** @return array{label: string, permissions: list<string>} */
    private function validated(Request $request): array
    {
        /** @var array{label: string, permissions?: array<array-key, string>} $data */
        $data = $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in(array_keys(PermissionCatalog::permissions()))],
        ], [], ['label' => 'rol adı', 'permissions' => 'izinler']);

        return ['label' => $data['label'], 'permissions' => array_values($data['permissions'] ?? [])];
    }

    /** @return array<string, array<string, string>> */
    private function permissionGroups(): array
    {
        $groups = [];

        foreach (PermissionCatalog::permissions() as $name => $meta) {
            $groups[$meta['group']][$name] = $meta['label'];
        }

        return $groups;
    }
}
