<?php

namespace App\Modules\Accounting\Support;

use App\Modules\Accounting\Enums\CashAccountType;
use App\Modules\Accounting\Enums\CashMovementType;
use App\Modules\Accounting\Enums\CurrentAccountType;
use App\Modules\Accounting\Enums\PaymentDirection;
use App\Modules\Accounting\Enums\PaymentMethod;
use App\Modules\Accounting\Enums\PaymentStatus;
use App\Modules\Accounting\Enums\TransactionType;
use App\Modules\Accounting\Models\AccountTransaction;
use App\Modules\Accounting\Models\CashAccount;
use App\Modules\Accounting\Models\CashMovement;
use App\Modules\Accounting\Models\CurrentAccount;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\Decimal;
use App\Modules\Core\Support\DocumentNumbers;
use App\Modules\Core\Support\Money;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Tahsilat, para iadesi, tedarikçi ödemesi ve bunların iptali. Her kayıt cari ve kasa hareketiyle aynı
 * transaction'da yazılır. Kilit sırası: servis → cari hesap → kasa; numara kilitlerden sonra alınır.
 * Aynı form anahtarı (idempotency_key) ikinci kez gelirse yeni kayıt açılmaz, ilk kayıt döner.
 */
class PaymentService
{
    public const SOURCE = 'payment';

    public function __construct(
        private readonly AccountLedger $accounts,
        private readonly CashLedger $cash,
        private readonly DocumentNumbers $numbers,
        private readonly ActivityLogger $activity,
    ) {}

    /** @param  array<string, mixed>  $data  amount, cash_account_id, paid_at, description, service_order_id, idempotency_key */
    public function collect(CurrentAccount $account, array $data, Employee $actor): Payment
    {
        $this->numbers->prepare('payment');

        return $this->transaction(function () use ($account, $data, $actor): Payment {
            $service = empty($data['service_order_id']) ? null : ServiceOrder::query()->lockForUpdate()->find((int) $data['service_order_id']);

            if (! empty($data['service_order_id']) && $service === null) {
                throw new BusinessRuleViolation('Servis bulunamadı.', 'service_order_id');
            }

            return $this->collectLocked($account, $data, $actor, $service);
        });
    }

    /**
     * Çağıranın transaction'ı içinde tahsilat (teslim ekranı). Servis verilirse çağıran onu kilitlemiş, numara
     * sayacını (payment) transaction'dan önce hazırlamış olmalıdır.
     *
     * @param  array<string, mixed>  $data
     */
    public function collectLocked(CurrentAccount $account, array $data, Employee $actor, ?ServiceOrder $service): Payment
    {
        if ($account->account_type !== CurrentAccountType::Customer) {
            throw new BusinessRuleViolation('Tahsilat yalnız müşteri hesabına yazılır.');
        }

        $label = 'Tahsilat';

        if ($service !== null) {
            if ($service->customer_id !== $account->customer_id || ! $service->isVisibleTo($actor)) {
                throw new BusinessRuleViolation('Bu servis bu müşteriye ait değil.', 'service_order_id');
            }

            if ($service->status === ServiceStatus::Cancelled) {
                throw new BusinessRuleViolation('İptal edilmiş servise tahsilat bağlanamaz.', 'service_order_id');
            }

            $label = ($service->closed_at === null ? 'Kapora ' : 'Tahsilat ').$service->tracking_no;
        }

        return $this->record($account, $data, $actor, PaymentDirection::In, $label, $service);
    }

    /** Müşteriye para iadesi: en çok müşterinin alacağı kadar. @param  array<string, mixed>  $data */
    public function refund(CurrentAccount $account, array $data, Employee $actor): Payment
    {
        if ($account->account_type !== CurrentAccountType::Customer) {
            throw new BusinessRuleViolation('Para iadesi yalnız müşteri hesabından yapılır.');
        }

        AccountingInput::description($data['description'] ?? null, 'description', 'İade nedenini yazın.');
        $this->numbers->prepare('payment');

        return $this->transaction(fn (): Payment => $this->record($account, $data, $actor, PaymentDirection::Out, 'Para iadesi', null, limitToCredit: true));
    }

    /** @param  array<string, mixed>  $data */
    public function paySupplier(CurrentAccount $account, array $data, Employee $actor): Payment
    {
        if ($account->account_type !== CurrentAccountType::Supplier) {
            throw new BusinessRuleViolation('Bu ödeme yalnız tedarikçi hesabına yazılır.');
        }

        $this->numbers->prepare('payment');

        return $this->transaction(fn (): Payment => $this->record($account, $data, $actor, PaymentDirection::Out, 'Tedarikçi ödemesi', null));
    }

    /** İptal: cari ve kasa hareketleri ters kayıtla geri alınır; nakit kasa bu yüzden eksiye düşebilir. */
    public function cancel(Payment $payment, string $reason, Employee $actor): void
    {
        $reason = AccountingInput::description($reason, 'reason', 'İptal gerekçesi yazın.');

        if (! $payment->cashAccount()->firstOrFail()->isVisibleTo($actor)) {
            throw new BusinessRuleViolation('Bu kayıt başka bir şubenin hesabında; o şubenin yetkilisi iptal edebilir.');
        }

        $this->transaction(function () use ($payment, $reason, $actor): void {
            if ($payment->service_order_id !== null) {
                ServiceOrder::query()->lockForUpdate()->findOrFail($payment->service_order_id);
            }

            $this->accounts->lock((int) $payment->current_account_id);
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($locked->status === PaymentStatus::Cancelled) {
                throw new BusinessRuleViolation('Bu kayıt zaten iptal edilmiş.');
            }

            $description = $locked->payment_no.' iptali: '.$reason;
            $entry = AccountTransaction::query()->where('source_type', self::SOURCE)->where('source_id', $locked->id)->whereNull('reversal_of_id')->sole();
            $movement = CashMovement::query()->where('source_type', self::SOURCE)->where('source_id', $locked->id)->whereNull('reversal_of_id')->sole();

            $this->accounts->reverse($entry, $description, $actor);
            $this->cash->post([$this->cash->reversalEntry($movement, $description)], $actor, allowNegative: true);

            $locked->forceFill(['status' => PaymentStatus::Cancelled, 'updated_by' => $actor->id])->save();
            $this->activity->log('accounting.payment_cancelled', $locked, ['status' => 'completed'], ['status' => 'cancelled', 'payment_no' => $locked->payment_no, 'amount' => (string) $locked->amount, 'reason' => $reason], $actor);
        });
    }

    /** Servise bağlı geçerli tahsilatların toplamı. */
    public static function paidFor(int $serviceOrderId): string
    {
        return Decimal::round((string) (Payment::query()->where('service_order_id', $serviceOrderId)
            ->where('status', PaymentStatus::Completed->value)->where('direction', PaymentDirection::In->value)->sum('amount') ?: '0'), 2);
    }

    /**
     * Aynı kişiyle aynı gün yapılan nakit işlem yasal sınırı aşıyorsa uyarı metni (kayıt engellenmez).
     */
    public function cashWarning(Payment $payment): ?string
    {
        $limit = (string) config('platform.accounting.daily_cash_limit');

        if ($payment->method !== PaymentMethod::Cash || $limit === '') {
            return null;
        }

        $day = $payment->paid_at->copy()->timezone(AccountingInput::TIMEZONE);
        $total = Decimal::round((string) (Payment::query()
            ->where('current_account_id', $payment->current_account_id)->where('direction', $payment->direction->value)
            ->where('method', PaymentMethod::Cash->value)->where('status', PaymentStatus::Completed->value)
            ->whereBetween('paid_at', [$day->copy()->startOfDay()->utc(), $day->copy()->endOfDay()->utc()])->sum('amount') ?: '0'), 2);

        return Decimal::cmp($total, $limit) > 0
            ? 'Bu hesapla aynı gün yapılan nakit işlem '.Money::format($total).' oldu. '.Money::format($limit).' üstündeki ödemeler banka aracılığıyla yapılmalıdır; mali müşavirinize danışın.'
            : null;
    }

    /** @param  array<string, mixed>  $data */
    private function record(CurrentAccount $account, array $data, Employee $actor, PaymentDirection $direction, string $label, ?ServiceOrder $service, bool $limitToCredit = false): Payment
    {
        $amount = AccountingInput::amount($data['amount'] ?? '');
        $locked = $this->accounts->lock($account->id);
        $key = (string) ($data['idempotency_key'] ?? '');
        $existing = Payment::query()->where('idempotency_key', $key)->first();

        if ($existing !== null) {
            if ($existing->current_account_id !== $locked->id || $existing->direction !== $direction || Decimal::cmp((string) $existing->amount, $amount) !== 0) {
                throw new BusinessRuleViolation('Bu form daha önce başka bilgilerle kaydedilmiş. Sayfayı yenileyip tekrar deneyin.');
            }

            return $existing;
        }

        $date = AccountingInput::date($data['paid_at'] ?? null, $actor, 'paid_at');
        $cash = $this->usableAccount((int) ($data['cash_account_id'] ?? 0), $actor);
        $method = $this->method($data['method'] ?? null, $cash, $direction);

        if ($limitToCredit && Decimal::cmp(Decimal::add((string) $locked->balance, $amount, 2), '0') > 0) {
            $credit = Decimal::isNegative((string) $locked->balance) ? Decimal::neg((string) $locked->balance, 2) : '0.00';

            throw new BusinessRuleViolation('İade müşterinin alacağından ('.Money::format($credit).') fazla olamaz.', 'amount');
        }

        $this->cash->lock([$cash->id]);
        $note = trim((string) ($data['description'] ?? ''));
        $payment = new Payment;
        $payment->forceFill([
            'payment_no' => $this->numbers->next('payment'),
            'direction' => $direction,
            'current_account_id' => $locked->id,
            'cash_account_id' => $cash->id,
            'service_order_id' => $service?->id,
            'method' => $method,
            'amount' => $amount,
            'paid_at' => $date,
            'description' => $note === '' ? null : mb_substr($note, 0, 255),
            'status' => PaymentStatus::Completed,
            'idempotency_key' => $key,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ])->save();

        $in = $direction === PaymentDirection::In;
        [$accountType, $cashType] = match (true) {
            $in => [TransactionType::Collection, CashMovementType::Collection],
            $locked->account_type === CurrentAccountType::Supplier => [TransactionType::SupplierPayment, CashMovementType::SupplierPayment],
            default => [TransactionType::Refund, CashMovementType::Refund],
        };
        $description = $payment->payment_no.' '.$label.($note === '' ? '' : ' · '.$note);

        $this->accounts->post([new AccountEntry($locked->id, $accountType, $in ? Decimal::neg($amount, 2) : $amount, $date, $description, self::SOURCE, $payment->id)], $actor);
        // Kasa hareketi sonradan değiştirilemez: kişisel veri kalmasın diye müşteri adı yazılmaz, ekranda cariden okunur.
        $this->cash->post([new CashEntry($cash->id, $cashType, $in ? $amount : Decimal::neg($amount, 2), $date, $description, self::SOURCE, $payment->id)], $actor);
        $this->activity->log('accounting.payment_recorded', $payment, null, ['payment_no' => $payment->payment_no, 'type' => $accountType->value, 'account' => $locked->code, 'amount' => $amount, 'method' => $method->value, 'service_order_id' => $service?->id], $actor);

        return $payment;
    }

    private function usableAccount(int $id, Employee $actor): CashAccount
    {
        return CashAccount::query()->where('is_active', true)->visibleTo($actor)->find($id)
            ?? throw new BusinessRuleViolation('Şubenizin etkin bir kasa, banka veya POS hesabını seçin.', 'cash_account_id');
    }

    /** Nakit kasaya, kart POS'a, havale bankaya yazılır; tedarikçiye ödemede banka hesabından kart da kullanılabilir. */
    private function method(mixed $requested, CashAccount $cash, PaymentDirection $direction): PaymentMethod
    {
        $default = $cash->account_type->defaultMethod();
        $method = $requested === null || $requested === '' ? $default : PaymentMethod::from((string) $requested);
        $cardFromBank = $direction === PaymentDirection::Out && $cash->account_type === CashAccountType::Bank && $method === PaymentMethod::Card;

        if ($method !== $default && ! $cardFromBank) {
            throw new BusinessRuleViolation("{$method->label()} ödeme {$cash->account_type->label()} hesabına yazılamaz.", 'method');
        }

        return $method;
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $callback
     * @return T
     */
    private function transaction(\Closure $callback): mixed
    {
        return DB::connection(TenantContext::CONNECTION)->transaction($callback);
    }
}
