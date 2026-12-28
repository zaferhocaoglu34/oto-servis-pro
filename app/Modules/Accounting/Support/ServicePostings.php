<?php

namespace App\Modules\Accounting\Support;

use App\Modules\Accounting\Enums\TransactionType;
use App\Modules\Accounting\Models\CurrentAccount;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\Decimal;
use App\Modules\Service\Models\ServiceOrder;
use Ramsey\Uuid\Uuid;

/**
 * Servis modülünün cari kapısı: kapanışta müşteriye tek kalem borç yazar, geri almada ve iptalde ters kayıt,
 * revizyonda ters kayıt + yeni borç yazar. Çağıran servisi kilitlemiştir (servis → ürün → depo → cari).
 */
class ServicePostings
{
    public const SOURCE = 'service_order';

    public function __construct(
        private readonly CurrentAccountService $accounts,
        private readonly AccountLedger $ledger,
    ) {}

    /** Servisin cari borcunu güncel genel toplama getirir. Tutar aynıysa hareket yazılmaz. */
    public function sync(ServiceOrder $locked, Employee $actor): void
    {
        $current = $this->ledger->active(self::SOURCE, $locked->id);
        $total = (string) $locked->grand_total;

        if ($current !== null && Decimal::cmp((string) $current->debit, $total) === 0) {
            return;
        }

        $entries = $current === null ? [] : [$this->ledger->reversalEntry($current, 'Servis '.$locked->tracking_no.' revizyonu, eski tutar')];

        if (! Decimal::isZero($total)) {
            $entries[] = new AccountEntry(
                $this->accountFor($locked)->id,
                TransactionType::Service,
                $total,
                now(),
                'Servis '.$locked->tracking_no.($locked->revision_no > 0 ? " (revizyon {$locked->revision_no})" : ''),
                self::SOURCE,
                $locked->id,
                // Aynı kapanış iki kez yazılamaz: sürüm her durum değişikliğinde artar.
                idempotencyKey: Uuid::uuid5(Uuid::NAMESPACE_OID, self::SOURCE.":{$locked->uuid}:{$locked->lock_version}")->toString(),
            );
        }

        if ($entries !== []) {
            $this->ledger->post($entries, $actor);
        }
    }

    public function reverse(ServiceOrder $locked, string $reason, Employee $actor): void
    {
        $current = $this->ledger->active(self::SOURCE, $locked->id);

        if ($current !== null) {
            $this->ledger->reverse($current, 'Servis '.$locked->tracking_no.': '.$reason, $actor);
        }
    }

    public function accountFor(ServiceOrder $order): CurrentAccount
    {
        return CurrentAccount::query()->where('customer_id', $order->customer_id)->first()
            ?? $this->accounts->openForCustomer($order->customer()->firstOrFail());
    }
}
