<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\CurrentAccount;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Customer\Enums\CustomerType;
use App\Modules\Customer\Http\CustomerInput;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Support\CustomerSearch;
use App\Modules\Customer\Support\CustomerService;
use App\Modules\Panel\Http\Middleware\RequirePermission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Müşteri listesi, kartı, ekleme/düzenleme, silme ve KVKK anonimleştirme.
 */
class CustomerController extends Controller
{
    public function __construct(
        private readonly CustomerService $customers,
        private readonly CustomerSearch $search,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'tip' => ['nullable', Rule::enum(CustomerType::class)],
        ]);

        $customers = $this->search->query((string) ($filters['q'] ?? ''))
            ->when($filters['tip'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->withCount('vehicles')
            ->orderBy('display_name')
            ->paginate(25)
            ->withQueryString();

        return view('panel.customers.index', ['customers' => $customers, 'filters' => $filters]);
    }

    public function create(): View
    {
        return view('panel.customers.form', ['customer' => null, 'branches' => $this->branches()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = CustomerInput::validate($request);

        if (($warning = $this->duplicatePhoneWarning($request, $data['phone'])) !== null) {
            return $warning;
        }

        $customer = $this->customers->create($data, $this->actor($request));

        return redirect()->route('panel.customers.show', $customer)
            ->with('status', "{$customer->display_name} kaydedildi ({$customer->customer_no}).");
    }

    public function show(Request $request, Customer $customer): View
    {
        $employee = $this->actor($request);
        $customer->load(['vehicles' => fn ($q) => $q->with(['brand', 'vehicleModel'])->orderBy('plate'), 'preferredBranch']);

        return view('panel.customers.show', [
            'customer' => $customer,
            'account' => RequirePermission::allows($employee, ['cari.goruntule'])
                ? CurrentAccount::query()->where('customer_id', $customer->id)->first()
                : null,
            'history' => ActivityLog::query()
                ->where('subject_type', $customer->getMorphClass())
                ->where('subject_id', $customer->id)
                ->latest('id')
                ->limit(20)
                ->get(),
            'employees' => Employee::withTrashed()->get(['id', 'first_name', 'last_name'])->keyBy('id'),
        ]);
    }

    public function edit(Customer $customer): View|RedirectResponse
    {
        if ($customer->isAnonymized()) {
            return redirect()->route('panel.customers.show', $customer)->with('warning', 'Anonimleştirilmiş müşteri düzenlenemez.');
        }

        return view('panel.customers.form', ['customer' => $customer, 'branches' => $this->branches()]);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $data = CustomerInput::validate($request);

        if (($warning = $this->duplicatePhoneWarning($request, $data['phone'], $customer->id)) !== null) {
            return $warning;
        }

        try {
            $this->customers->update($customer, $data, $this->actor($request));
        } catch (BusinessRuleViolation $e) {
            throw $e->toValidationException();
        }

        return redirect()->route('panel.customers.show', $customer)->with('status', 'Müşteri bilgileri güncellendi.');
    }

    public function destroy(Request $request, Customer $customer): RedirectResponse
    {
        try {
            $this->customers->delete($customer, $this->actor($request));
        } catch (BusinessRuleViolation $e) {
            return back()->withErrors(['customer' => $e->getMessage()]);
        }

        return redirect()->route('panel.customers.index')->with('status', "{$customer->customer_no} silindi.");
    }

    public function anonymize(Request $request, Customer $customer): RedirectResponse
    {
        $request->validate(
            ['confirm_no' => ['required', 'string', Rule::in([$customer->customer_no])]],
            ['confirm_no.in' => 'Onay için müşteri numarasını ('.$customer->customer_no.') aynen yazın.'],
            ['confirm_no' => 'müşteri no'],
        );

        try {
            $this->customers->anonymize($customer, $this->actor($request));
        } catch (BusinessRuleViolation $e) {
            throw $e->toValidationException();
        }

        return redirect()->route('panel.customers.show', $customer)->with('status', 'Müşterinin kişisel verileri silindi; kayıt anonimleştirildi.');
    }

    /** Araç formunda sahip seçimi için en fazla 10 sonuç. */
    public function lookup(Request $request): JsonResponse
    {
        $term = (string) $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']])['q'];

        $results = $this->search->query($term)->orderBy('display_name')->limit(10)
            ->get(['id', 'uuid', 'customer_no', 'display_name', 'phone'])
            ->map(fn (Customer $c) => [
                'id' => $c->id,
                'label' => "{$c->display_name} · {$c->customer_no}".($c->phone ? ' · '.$c->phoneForDisplay() : ''),
            ]);

        return response()->json(['data' => $results]);
    }

    private function duplicatePhoneWarning(Request $request, ?string $phone, ?int $exceptId = null): ?RedirectResponse
    {
        if ($request->boolean('confirm_duplicate_phone')) {
            return null;
        }

        $matches = $this->customers->phoneMatches($phone, $exceptId);

        if ($matches->isEmpty()) {
            return null;
        }

        $names = $matches->map(fn (Customer $c) => "{$c->customer_no} ({$c->display_name})")->join(', ');

        return back()->withInput()
            ->withErrors(['phone' => "Bu numara {$names} kartında da kayıtlı. Aynı kişi değilse \"yine de kaydet\" kutusunu işaretleyin."])
            ->with('duplicate_phone', true);
    }

    /** @return Collection<int, Branch> */
    private function branches()
    {
        return Branch::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get();
    }

    private function actor(Request $request): Employee
    {
        /** @var Employee */
        return $request->attributes->get('employee');
    }
}
