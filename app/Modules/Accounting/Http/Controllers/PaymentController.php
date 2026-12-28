<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Enums\PaymentMethod;
use App\Modules\Accounting\Http\Controllers\Concerns\RunsAccountingActions;
use App\Modules\Accounting\Models\CurrentAccount;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Accounting\Support\PaymentService;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Tahsilat (cari.tahsilat), para iadesi, tedarikçi ödemesi, iptal (cari.odeme) ve yazdırılabilir makbuz. */
class PaymentController extends Controller
{
    use RunsAccountingActions;

    public function __construct(private readonly PaymentService $payments) {}

    public function collect(Request $request, CurrentAccount $account): RedirectResponse
    {
        $this->assertMaySee($request, $account);

        return $this->store($request, fn (array $data) => $this->payments->collect($account, $data, $this->actor($request)), 'Tahsilat kaydedildi');
    }

    public function refund(Request $request, CurrentAccount $account): RedirectResponse
    {
        $this->assertMaySee($request, $account);

        return $this->store($request, fn (array $data) => $this->payments->refund($account, $data, $this->actor($request)), 'Para iadesi kaydedildi');
    }

    public function paySupplier(Request $request, CurrentAccount $account): RedirectResponse
    {
        $this->assertMaySee($request, $account);

        return $this->store($request, fn (array $data) => $this->payments->paySupplier($account, $data, $this->actor($request)), 'Tedarikçi ödemesi kaydedildi');
    }

    public function cancel(Request $request, Payment $payment): RedirectResponse
    {
        $this->assertMaySee($request, $payment->account()->firstOrFail());
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'max:200']], [], ['reason' => 'iptal gerekçesi'])['reason'];

        return $this->run(fn () => $this->payments->cancel($payment, $reason, $this->actor($request)), $payment->payment_no.' iptal edildi; cari ve kasa hareketleri geri alındı.');
    }

    public function receipt(Request $request, Payment $payment): View
    {
        $payment->load(['account.customer', 'cashAccount.branch', 'serviceOrder.vehicle', 'creator']);
        $this->assertMaySee($request, $payment->account()->firstOrFail());

        return view('panel.accounting.receipt', ['payment' => $payment]);
    }

    /** @param  callable(array<string, mixed>): Payment  $action */
    private function store(Request $request, callable $action, string $message): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'string', 'max:20'],
            'cash_account_id' => ['required', 'integer'],
            'method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'paid_at' => ['nullable', 'date_format:Y-m-d'],
            'service_order_id' => ['nullable', 'integer'],
            'description' => ['nullable', 'string', 'max:200'],
            'idempotency_key' => ['required', 'uuid'],
        ], [], ['amount' => 'tutar', 'cash_account_id' => 'kasa/banka hesabı', 'method' => 'ödeme yöntemi', 'paid_at' => 'tarih', 'description' => 'açıklama']);

        try {
            $payment = $action($data);
        } catch (BusinessRuleViolation $e) {
            return back()->withInput()->withErrors([$e->field => $e->getMessage()]);
        }

        $response = back()->with('status', "{$message}: {$payment->payment_no}.");
        $warning = $this->payments->cashWarning($payment);

        return $warning === null ? $response : $response->with('warning', $warning);
    }
}
