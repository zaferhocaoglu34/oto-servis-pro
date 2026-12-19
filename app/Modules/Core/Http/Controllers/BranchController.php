<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Platform\Exceptions\PlanLimitReached;
use App\Modules\Platform\Support\PlanLimits;
use App\Modules\Tenancy\Http\Middleware\IdentifyTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Şubeler: liste, ekleme, düzenleme, pasifleştirme. Paketteki şube sınırı eklemede ve yeniden
 * etkinleştirmede kontrol edilir. Varsayılan şube pasifleştirilemez.
 */
class BranchController extends Controller
{
    public function __construct(
        private readonly PlanLimits $limits,
        private readonly ActivityLogger $activity,
    ) {}

    public function index(Request $request): View
    {
        return view('panel.branches.index', [
            'branches' => Branch::query()->withCount('employees')->orderByDesc('is_default')->orderBy('name')->get(),
            'branchLimit' => $this->limits->limit(IdentifyTenant::tenant($request), 'branches.max'),
        ]);
    }

    public function create(): View
    {
        return view('panel.branches.form', ['branch' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules(null), [], $this->attributeNames());

        try {
            $this->limits->ensureCanAdd(IdentifyTenant::tenant($request), 'branches.max', Branch::query()->where('is_active', true)->count());
        } catch (PlanLimitReached $e) {
            return back()->withInput()->withErrors(['name' => $e->getMessage()]);
        }

        $branch = Branch::query()->create($data + ['is_active' => true, 'is_default' => false]);
        $this->activity->log('branch.created', $branch, null, $data);

        return redirect()->route('panel.branches.index')->with('status', "{$branch->name} şubesi eklendi.");
    }

    public function edit(Branch $branch): View
    {
        return view('panel.branches.form', ['branch' => $branch]);
    }

    public function update(Request $request, Branch $branch): RedirectResponse
    {
        $data = $request->validate($this->rules($branch), [], $this->attributeNames());
        $active = $request->boolean('is_active');

        if (! $active && $branch->is_default) {
            return back()->withInput()->withErrors(['is_active' => 'Varsayılan şube pasifleştirilemez.']);
        }

        if ($active && ! $branch->is_active) {
            try {
                $this->limits->ensureCanAdd(IdentifyTenant::tenant($request), 'branches.max', Branch::query()->where('is_active', true)->count());
            } catch (PlanLimitReached $e) {
                return back()->withInput()->withErrors(['is_active' => $e->getMessage()]);
            }
        }

        $old = $branch->only(array_merge(array_keys($data), ['is_active']));
        $branch->fill($data + ['is_active' => $active])->save();
        $this->activity->log('branch.updated', $branch, $old, $branch->only(array_keys($old)));

        return redirect()->route('panel.branches.index')->with('status', "{$branch->name} şubesi güncellendi.");
    }

    /** @return array<string, mixed> */
    private function rules(?Branch $branch): array
    {
        return [
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', Rule::unique('tenant.branches', 'code')->ignore($branch?->id)],
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ()-]{10,20}$/'],
            'email' => ['nullable', 'email', 'max:191'],
            'city' => ['nullable', 'string', 'max:60'],
            'district' => ['nullable', 'string', 'max:60'],
            'address' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    private function attributeNames(): array
    {
        return ['code' => 'şube kodu', 'name' => 'şube adı', 'phone' => 'telefon', 'email' => 'e-posta', 'city' => 'il', 'district' => 'ilçe', 'address' => 'adres'];
    }
}
