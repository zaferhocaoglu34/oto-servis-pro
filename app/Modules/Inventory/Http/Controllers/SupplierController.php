<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Http\Controllers\Concerns\RunsStockActions;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Inventory\Support\SupplierService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Tedarikçiler (stok.yonet). */
class SupplierController extends Controller
{
    use RunsStockActions;

    public function __construct(private readonly SupplierService $suppliers) {}

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        return view('panel.stock.suppliers.index', [
            'suppliers' => Supplier::query()
                ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('company_name', 'like', '%'.addcslashes($q, '\\%_').'%')->orWhere('supplier_no', $q)->orWhere('tax_number', $q)))
                ->withCount('purchases')->orderBy('company_name')->paginate(30)->withQueryString(),
            'q' => $q,
        ]);
    }

    public function create(): View
    {
        return view('panel.stock.suppliers.form', ['supplier' => new Supplier]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        return $this->run(fn () => $this->suppliers->create($data, $this->actor($request)), 'Tedarikçi kaydedildi.', fn () => redirect()->route('panel.stock.suppliers.index'));
    }

    public function edit(Supplier $supplier): View
    {
        return view('panel.stock.suppliers.form', ['supplier' => $supplier]);
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $data = $this->validated($request);

        return $this->run(fn () => $this->suppliers->update($supplier, $data, $this->actor($request)), 'Tedarikçi güncellendi.', fn () => redirect()->route('panel.stock.suppliers.index'));
    }

    public function destroy(Request $request, Supplier $supplier): RedirectResponse
    {
        return $this->run(fn () => $this->suppliers->delete($supplier, $this->actor($request)), 'Tedarikçi silindi.', fn () => redirect()->route('panel.stock.suppliers.index'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'company_name' => ['required', 'string', 'max:255'],
            'tax_number' => ['nullable', 'regex:/^\d{10,11}$/'],
            'tax_office' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:191'],
            'address' => ['nullable', 'string', 'max:1000'],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['tax_number.regex' => 'Vergi no 10 (VKN) veya 11 (TCKN) haneli olmalı.'], [
            'company_name' => 'ünvan', 'tax_number' => 'vergi no', 'tax_office' => 'vergi dairesi', 'phone' => 'telefon',
            'email' => 'e-posta', 'address' => 'adres', 'contact_person' => 'yetkili', 'notes' => 'not',
        ]);
    }
}
