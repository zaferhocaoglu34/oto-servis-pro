<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Enums\CashAccountType;
use App\Modules\Accounting\Enums\CashMovementType;
use App\Modules\Accounting\Http\Controllers\Concerns\RunsAccountingActions;
use App\Modules\Accounting\Models\CashAccount;
use App\Modules\Accounting\Models\CashMovement;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Accounting\Support\AccountingInput;
use App\Modules\Accounting\Support\CashAccountService;
use App\Modules\Accounting\Support\PaymentService;
use App\Modules\Core\Models\Branch;
use App\Modules\Panel\Support\PanelAccess;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Kasa, banka ve POS hesapları (cari.odeme). Şubeye bağlı personel yalnız kendi şubelerinin hesaplarını görür. */
class CashAccountController extends Controller
{
    use RunsAccountingActions;

    private const CARD = [
        'name' => ['required', 'string', 'max:100'],
        'bank_name' => ['nullable', 'string', 'max:100'],
        'iban' => ['nullable', 'string', 'max:42'],
    ];

    private const NAMES = [
        'branch_id' => 'şube', 'account_type' => 'hesap türü', 'name' => 'hesap adı', 'bank_name' => 'banka', 'iban' => 'IBAN', 'type' => 'hareket türü',
        'amount' => 'tutar', 'date' => 'tarih', 'description' => 'açıklama', 'from_id' => 'çıkış hesabı', 'to_id' => 'giriş hesabı', 'commission' => 'komisyon', 'reason' => 'gerekçe',
    ];

    public function __construct(private readonly CashAccountService $service) {}

    public function index(Request $request): View
    {
        return view('panel.accounting.cash.index', [
            'accounts' => CashAccount::query()->with('branch')->visibleTo($this->actor($request))->orderByDesc('is_active')->orderBy('branch_id')->inMenuOrder()->get(),
            'usable' => $this->usableCashAccounts($request),
            'branches' => $this->branches($request),
            'types' => CashAccountType::cases(),
            'today' => now(AccountingInput::TIMEZONE)->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::in($this->branches($request)->modelKeys())],
            'account_type' => ['required', Rule::enum(CashAccountType::class)],
        ] + self::CARD, [], self::NAMES);

        return $this->run(fn () => $this->service->create($data, $this->actor($request)), 'Hesap eklendi.');
    }

    public function show(Request $request, CashAccount $cashAccount): View
    {
        $this->assertVisible($request, $cashAccount);

        $movements = $cashAccount->movements()->with(['creator', 'reversal'])->orderByDesc('id')->paginate(50);

        return view('panel.accounting.cash.show', [
            'account' => $cashAccount->load('branch'),
            'movements' => $movements,
            'payments' => Payment::query()->with('account')->whereIn('id', collect($movements->items())->where('source_type', PaymentService::SOURCE)->pluck('source_id')->unique())->get()->keyBy('id'),
            'manualTypes' => CashMovementType::manual(),
            'today' => now(AccountingInput::TIMEZONE)->toDateString(),
        ]);
    }

    public function update(Request $request, CashAccount $cashAccount): RedirectResponse
    {
        $this->assertVisible($request, $cashAccount);
        $data = $request->validate(['is_active' => ['nullable', 'boolean']] + self::CARD, [], self::NAMES);

        return $this->run(fn () => $this->service->update($cashAccount, $data, $this->actor($request)), 'Hesap güncellendi.');
    }

    public function storeMovement(Request $request, CashAccount $cashAccount): RedirectResponse
    {
        $this->assertVisible($request, $cashAccount);
        $data = $request->validate([
            'type' => ['required', Rule::enum(CashMovementType::class)],
            'amount' => ['required', 'string', 'max:20'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:200'],
            'idempotency_key' => ['required', 'uuid'],
        ], [], self::NAMES);

        return $this->run(fn () => $this->service->record($cashAccount, $data, $this->actor($request)), 'Hareket kaydedildi.');
    }

    public function transfer(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'from_id' => ['required', 'integer'],
            'to_id' => ['required', 'integer', 'different:from_id'],
            'amount' => ['required', 'string', 'max:20'],
            'commission' => ['nullable', 'string', 'max:20'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:150'],
            'idempotency_key' => ['required', 'uuid'],
        ], ['to_id.different' => 'Çıkış ve giriş hesabı aynı olamaz.'], self::NAMES);
        $find = fn (string $field): CashAccount => CashAccount::query()->visibleTo($this->actor($request))->findOrFail((int) $data[$field]);

        return $this->run(fn () => $this->service->transfer($find('from_id'), $find('to_id'), $data, $this->actor($request)), 'Transfer kaydedildi.');
    }

    public function reverse(Request $request, CashAccount $cashAccount, CashMovement $movement): RedirectResponse
    {
        $this->assertVisible($request, $cashAccount);
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'max:200']], [], self::NAMES)['reason'];

        return $this->run(fn () => $this->service->reverse($movement, $reason, $this->actor($request)), 'Ters kayıt yazıldı.');
    }

    private function assertVisible(Request $request, CashAccount $account): void
    {
        abort_unless($account->isVisibleTo($this->actor($request)), 404);
    }

    /** @return Collection<int, Branch> */
    private function branches(Request $request): Collection
    {
        $actor = $this->actor($request);

        return PanelAccess::seesAllBranches($actor)
            ? Branch::query()->where('is_active', true)->orderBy('name')->get()
            : $actor->branches()->where('is_active', true)->orderBy('name')->get();
    }
}
