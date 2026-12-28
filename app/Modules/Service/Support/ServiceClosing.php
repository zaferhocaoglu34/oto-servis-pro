<?php

namespace App\Modules\Service\Support;

use App\Modules\Accounting\Models\CurrentAccount;
use App\Modules\Accounting\Support\AccountLedger;
use App\Modules\Accounting\Support\PaymentService;
use App\Modules\Accounting\Support\ServicePostings;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\Decimal;
use App\Modules\Core\Support\Money;
use App\Modules\Panel\Http\Middleware\RequirePermission;
use App\Modules\Service\Enums\LineStatus;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Models\ServiceOrderItem;

/**
 * Servisin mali kapanışı (Aşama 8): tutarın kilitlenmesi ve cari borç, geri açma, borçla teslim kuralı.
 * Bütün yöntemler servisi kilitlemiş çağıranın transaction'ında çalışır ve servisi kaydetmez; kaydı çağıran yapar.
 */
class ServiceClosing
{
    public function __construct(
        private readonly ServicePricing $pricing,
        private readonly ServicePostings $postings,
        private readonly AccountLedger $ledger,
        private readonly PaymentService $payments,
    ) {}

    /**
     * Tutarı kilitler ve müşteriye tek kalem borç yazar.
     *
     * @param  array<string, mixed>  $data  confirm_zero_price, expected_total (ekranda görülen genel toplam)
     */
    public function close(ServiceOrder $locked, Employee $actor, array $data): void
    {
        $this->prepare($locked, $data);
        $locked->forceFill(['closed_at' => now(), 'closed_by' => $actor->id, 'is_locked' => true]);
        $this->postings->sync($locked, $actor);
    }

    /** Teslimden önce servisi işleme geri alır: borç ters kayıtla silinir, tutar yeniden değiştirilebilir. */
    public function reopen(ServiceOrder $locked, Employee $actor, string $reason): void
    {
        $this->postings->reverse($locked, $reason, $actor);
        $locked->forceFill(['closed_at' => null, 'closed_by' => null, 'is_locked' => false]);
    }

    /**
     * Revizyonu tamamlar: toplam değiştiyse eski borç ters kayıtla kapanır, yeni borç yazılır.
     *
     * @param  array<string, mixed>  $data
     */
    public function completeRevision(ServiceOrder $locked, Employee $actor, array $data): void
    {
        $this->prepare($locked, $data);
        $locked->forceFill(['is_locked' => true]);
        $this->postings->sync($locked, $actor);
    }

    /**
     * Teslim denetimi. Formda tahsilat varsa önce o yazılır; servis tümüyle ödenmiş veya müşterinin borcu yoksa
     * teslim serbesttir. Borç kalıyorsa açık bakiyeli teslim yetkisi, risk limitini aşıyorsa sahip/yönetici gerekir.
     *
     * @param  array<string, mixed>  $data  collection_amount, collection_cash_account_id, collection_key, collection_description
     */
    public function settleDelivery(ServiceOrder $locked, Employee $actor, array $data): void
    {
        if ($locked->closed_at === null) {
            throw new BusinessRuleViolation('Bu servis henüz kapatılmamış. Satırları fiyatlandırıp servisi kapattıktan sonra teslim edin.');
        }

        $account = $this->postings->accountFor($locked);

        if (trim((string) ($data['collection_amount'] ?? '')) !== '') {
            $this->collect($locked, $actor, $data, $account);
        }

        $account = $this->ledger->lock($account->id);
        $balance = (string) $account->balance;

        if (Decimal::cmp($balance, '0') <= 0 || Decimal::cmp(PaymentService::paidFor($locked->id), (string) $locked->grand_total) >= 0) {
            return;
        }

        if (! RequirePermission::allows($actor, ['servis.acik_bakiyeli_teslim'])) {
            throw new BusinessRuleViolation('Müşterinin '.Money::format($balance).' borcu var. Tahsilat alın veya açık bakiyeli teslim yetkisi olan birine danışın.');
        }

        if ($account->risk_limit !== null && Decimal::cmp($balance, (string) $account->risk_limit) > 0 && ! RequirePermission::allows($actor, ['cari.odeme'])) {
            throw new BusinessRuleViolation('Müşterinin borcu '.Money::format($balance).', risk limiti '.Money::format((string) $account->risk_limit).'. Limit aşımında yalnız işletme sahibi veya yöneticisi teslim edebilir.');
        }
    }

    /** @param  array<string, mixed>  $data */
    private function collect(ServiceOrder $locked, Employee $actor, array $data, CurrentAccount $account): void
    {
        if (! RequirePermission::allows($actor, ['cari.tahsilat'])) {
            throw new BusinessRuleViolation('Tahsilat alma yetkiniz yok.', 'collection_amount');
        }

        try {
            $this->payments->collectLocked($account, [
                'amount' => $data['collection_amount'],
                'cash_account_id' => $data['collection_cash_account_id'] ?? null,
                'idempotency_key' => $data['collection_key'] ?? '',
            ], $actor, $locked);
        } catch (BusinessRuleViolation $e) {
            throw new BusinessRuleViolation($e->getMessage(), match ($e->field) {
                'amount' => 'collection_amount',
                'cash_account_id' => 'collection_cash_account_id',
                default => 'form',
            });
        }
    }

    /** @param  array<string, mixed>  $data */
    private function prepare(ServiceOrder $locked, array $data): void
    {
        $this->pricing->refreshTotals($locked);
        $items = ServiceOrderItem::query()->where('service_order_id', $locked->id)->where('status', '!=', LineStatus::Cancelled->value)->get();
        $drafts = $items->where('status', LineStatus::Draft)->count();

        if ($drafts > 0) {
            throw new BusinessRuleViolation("Onay bekleyen {$drafts} satır var. Müşteriye onaylatın veya satırları silin.");
        }

        $expected = trim((string) ($data['expected_total'] ?? ''));

        if ($expected !== '' && Decimal::cmp($expected, (string) $locked->grand_total) !== 0) {
            throw new BusinessRuleViolation('Servis tutarı siz sayfayı açtıktan sonra '.Money::format((string) $locked->grand_total).' oldu. Sayfayı yenileyip kontrol edin.');
        }

        $unpriced = $items->filter(fn (ServiceOrderItem $i) => Decimal::isZero((string) $i->unit_price))->count();

        if (($unpriced > 0 || $items->isEmpty()) && ! ($data['confirm_zero_price'] ?? false)) {
            throw new BusinessRuleViolation($unpriced > 0 ? "Fiyatı 0 olan {$unpriced} satır var. Fiyat yazın veya ücretsiz olduğunu işaretleyin." : 'Serviste ücretli satır yok. Ücretsiz olduğunu işaretleyin.', 'confirm_zero_price');
        }
    }
}
