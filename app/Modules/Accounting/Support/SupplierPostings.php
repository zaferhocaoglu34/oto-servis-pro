<?php

namespace App\Modules\Accounting\Support;

use App\Modules\Accounting\Enums\TransactionType;
use App\Modules\Accounting\Models\AccountTransaction;
use App\Modules\Accounting\Models\CurrentAccount;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\Decimal;
use App\Modules\Inventory\Enums\PurchaseStatus;
use App\Modules\Inventory\Models\PurchaseInvoice;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/**
 * Alış faturasının tedarikçi carisine yansıması: kesinleşince borcumuz artar (alacak), iptalde ters kayıt yazılır.
 * Aşama 8'den önce kesinleşen faturalar backfill() ile bir kez aktarılır; fatura başına sabit anahtar tekrarı önler.
 */
class SupplierPostings
{
    public const SOURCE = 'purchase_invoice';

    public function __construct(
        private readonly CurrentAccountService $accounts,
        private readonly AccountLedger $ledger,
    ) {}

    /** Faturayı kilitlemiş çağıranın transaction'ında çalışır. */
    public function record(PurchaseInvoice $invoice, ?Employee $actor): ?AccountTransaction
    {
        $total = (string) $invoice->grand_total;

        if (Decimal::isZero($total)) {
            return null;
        }

        return $this->ledger->post([new AccountEntry(
            $this->accountFor((int) $invoice->supplier_id)->id,
            TransactionType::Purchase,
            Decimal::neg($total, 2),
            AccountingInput::day($invoice->invoice_date->toDateString()),
            'Alış faturası '.$invoice->invoice_no,
            self::SOURCE,
            $invoice->id,
            idempotencyKey: self::key($invoice->id),
        )], $actor)[0];
    }

    public function reverse(PurchaseInvoice $invoice, ?Employee $actor): void
    {
        $entry = $this->ledger->active(self::SOURCE, $invoice->id);

        if ($entry !== null) {
            $this->ledger->reverse($entry, 'Alış iptali '.$invoice->invoice_no, $actor);
        }
    }

    /**
     * Tedarikçilere cari hesap açar, kesinleşmiş ve henüz aktarılmamış faturaları borç yazar. Tekrar çalıştırılabilir.
     *
     * @return array{accounts: int, invoices: int}
     */
    public function backfill(): array
    {
        $connection = DB::connection(TenantContext::CONNECTION);
        $result = ['accounts' => 0, 'invoices' => 0];

        foreach (Supplier::query()->orderBy('id')->pluck('id') as $id) {
            $opened = $connection->transaction(function () use ($id): bool {
                Supplier::query()->lockForUpdate()->findOrFail($id);
                $missing = ! CurrentAccount::query()->where('supplier_id', $id)->exists();
                $this->accountFor((int) $id);

                return $missing;
            });
            $result['accounts'] += $opened ? 1 : 0;
        }

        foreach (PurchaseInvoice::query()->where('status', PurchaseStatus::Posted->value)->orderBy('id')->pluck('id') as $id) {
            $moved = $connection->transaction(function () use ($id): bool {
                $invoice = PurchaseInvoice::query()->lockForUpdate()->findOrFail($id);

                return $invoice->status === PurchaseStatus::Posted
                    && ! AccountTransaction::query()->where('idempotency_key', self::key($invoice->id))->exists()
                    && $this->record($invoice, null) !== null;
            });
            $result['invoices'] += $moved ? 1 : 0;
        }

        return $result;
    }

    private function accountFor(int $supplierId): CurrentAccount
    {
        return CurrentAccount::query()->where('supplier_id', $supplierId)->first()
            ?? $this->accounts->openForSupplier(Supplier::query()->withTrashed()->findOrFail($supplierId));
    }

    private static function key(int $invoiceId): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_OID, self::SOURCE.':'.$invoiceId)->toString();
    }
}
