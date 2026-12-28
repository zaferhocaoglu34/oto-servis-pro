<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Enums\CurrentAccountType;
use App\Modules\Accounting\Http\Controllers\Concerns\RunsAccountingActions;
use App\Modules\Accounting\Models\AccountTransaction;
use App\Modules\Accounting\Models\CurrentAccount;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Accounting\Support\AccountingInput;
use App\Modules\Accounting\Support\AccountStatement;
use App\Modules\Accounting\Support\ManualEntries;
use App\Modules\Accounting\Support\PaymentService;
use App\Modules\Accounting\Support\ServicePostings;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Service\Models\ServiceOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Cari hesap listesi, tarih aralıklı ekstre, elle kayıt ve risk limiti. Müşteri carisi cari.goruntule,
 * tedarikçi carisi ayrıca maliyet.goruntule ister.
 */
class AccountController extends Controller
{
    use RunsAccountingActions;

    public function __construct(private readonly ManualEntries $entries) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'tur' => ['nullable', Rule::in(['customer', 'supplier'])],
            'q' => ['nullable', 'string', 'max:100'],
            'bakiye' => ['nullable', Rule::in(['borclu', 'alacakli'])],
        ]);
        $type = CurrentAccountType::from($filters['tur'] ?? 'customer');
        $seesSuppliers = $this->can($request, 'maliyet.goruntule');
        abort_if($type === CurrentAccountType::Supplier && ! $seesSuppliers, 403, 'Bu işlem için yetkiniz yok.');
        $q = trim((string) ($filters['q'] ?? ''));

        return view('panel.accounting.index', [
            'accounts' => CurrentAccount::query()->where('account_type', $type->value)
                ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($q, '\\%_').'%')->orWhere('code', $q)))
                ->when(($filters['bakiye'] ?? '') === 'borclu', fn ($query) => $query->where('balance', '>', 0))
                ->when(($filters['bakiye'] ?? '') === 'alacakli', fn ($query) => $query->where('balance', '<', 0))
                ->orderBy('name')->orderBy('id')->paginate(30)->withQueryString(),
            'type' => $type,
            'filters' => $filters,
            'seesSuppliers' => $seesSuppliers,
        ]);
    }

    public function show(Request $request, CurrentAccount $account, AccountStatement $statement): View
    {
        $this->assertMaySee($request, $account);
        $filters = $request->validate([
            'bas' => ['nullable', 'date_format:Y-m-d'],
            'bit' => ['nullable', 'date_format:Y-m-d'],
            'servis' => ['nullable', 'integer'],
        ], [], ['bas' => 'başlangıç tarihi', 'bit' => 'bitiş tarihi']);
        $to = $filters['bit'] ?? now(AccountingInput::TIMEZONE)->toDateString();
        $from = $filters['bas'] ?? now(AccountingInput::TIMEZONE)->subMonths(3)->toDateString();
        $result = $statement->build($account, $from, $to);
        $transactions = collect($result['rows'])->pluck('transaction');

        return view('panel.accounting.show', [
            'account' => $account->load(['customer', 'supplier']),
            'statement' => $result,
            'from' => $from,
            'to' => $to,
            'today' => now(AccountingInput::TIMEZONE)->toDateString(),
            'payments' => Payment::query()->whereIn('id', $transactions->where('source_type', PaymentService::SOURCE)->pluck('source_id')->unique())->get()->keyBy('id'),
            'services' => ServiceOrder::query()->visibleTo($this->actor($request))->whereIn('id', $transactions->where('source_type', ServicePostings::SOURCE)->pluck('source_id')->unique())->get(['id', 'uuid'])->keyBy('id'),
            'openServices' => $account->customer_id === null ? collect() : ServiceOrder::query()->visibleTo($this->actor($request))->with('vehicle')
                ->where('customer_id', $account->customer_id)->where('status', '!=', ServiceStatus::Cancelled->value)->orderByDesc('id')->limit(20)->get(),
            'selectedService' => (int) ($filters['servis'] ?? 0),
            'cashAccounts' => $this->usableCashAccounts($request),
            'canCollect' => $this->can($request, 'cari.tahsilat'),
            'canManage' => $this->can($request, 'cari.odeme'),
        ]);
    }

    public function storeEntry(Request $request, CurrentAccount $account): RedirectResponse
    {
        $this->assertMaySee($request, $account);
        $data = $request->validate([
            'side' => ['required', Rule::in(['debit', 'credit'])],
            'kind' => ['required', Rule::in(['opening', 'manual'])],
            'amount' => ['required', 'string', 'max:20'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:200'],
            'idempotency_key' => ['required', 'uuid'],
        ], [], ['side' => 'yön', 'kind' => 'kayıt türü', 'amount' => 'tutar', 'date' => 'tarih', 'description' => 'açıklama']);

        return $this->run(fn () => $this->entries->record($account, $data, $this->actor($request)), 'Cari kaydı eklendi.');
    }

    public function reverseEntry(Request $request, CurrentAccount $account, AccountTransaction $transaction): RedirectResponse
    {
        $this->assertMaySee($request, $account);
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'max:200']], [], ['reason' => 'gerekçe'])['reason'];

        return $this->run(fn () => $this->entries->reverse($account, $transaction, $reason, $this->actor($request)), 'Ters kayıt yazıldı.');
    }

    public function riskLimit(Request $request, CurrentAccount $account): RedirectResponse
    {
        $this->assertMaySee($request, $account);
        $limit = $request->validate(['risk_limit' => ['nullable', 'string', 'max:20']], [], ['risk_limit' => 'risk limiti'])['risk_limit'] ?? null;

        return $this->run(fn () => $this->entries->setRiskLimit($account, $limit, $this->actor($request)), 'Risk limiti kaydedildi.');
    }
}
