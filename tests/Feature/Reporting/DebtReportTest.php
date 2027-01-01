<?php

namespace Tests\Feature\Reporting;

use App\Modules\Accounting\Enums\CashAccountType;
use App\Modules\Accounting\Models\CurrentAccount;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\PurchaseInvoice;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Support\InteractsWithAccounting;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\Support\InteractsWithReports;
use Tests\TestCase;

/** Alacak yaşı ve tedarikçi vadeleri: grup toplamı cari bakiyesine eşit olmalı (Aşama 10). */
class DebtReportTest extends TestCase
{
    use InteractsWithAccounting;
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use InteractsWithReports;
    use RefreshDatabase;

    public function test_receivable_ages_follow_services_payments_refunds_and_revisions(): void
    {
        $this->travelTo(Carbon::parse('2027-01-05 10:00', 'Europe/Istanbul')->utc());
        $this->bootAccounting('raporalacak');
        $old = $this->closedService('1000', '34 YAS 01');
        $customer = $this->db(fn () => Customer::query()->findOrFail($old->customer_id));
        $account = $this->accountOf($old);
        $this->at('2027-03-01 10:00');
        $middle = $this->closedService('500', '34 YAS 02', $customer);
        $this->at('2027-04-10 10:00');
        $new = $this->closedService('300', '34 YAS 03', $customer);

        // Yeni servise bağlı 350: 300'ü kendi borcunu, 50'si en eskiyi kapatır. Bağlı olmayan 100 de en eskiden düşer.
        $this->collect($account, '350', ['service_order_id' => $new->id, 'confirm_over' => '1'])->assertSessionHasNoErrors();
        $this->collect($account, '100')->assertSessionHasNoErrors();
        $this->at('2027-04-15 10:00');
        $row = $this->rows($this->report('alacak', '2027-04-15'), 'Borçlu müşteriler')['Ayşe Borçlu'];
        $this->assertSame(['0.00', '500.00', '0.00', '850.00', '1350.00', '100'], [$row['d30'], $row['d60'], $row['d90'], $row['older'], $row['total'], $row['oldest']]);
        $this->assertSame($this->balanceOf($old), $row['total']);

        // Revizyon borcu yeniden yazar ama yaşı değiştirmez.
        $this->deliver($old, ['open_balance_reason' => 'Bilinen müşteri', 'confirm_open_balance' => '1'])->assertSessionHasNoErrors();
        $this->send("servisler/{$old->uuid}/revizyon", ['reason' => 'x', 'lock_version' => $this->reload($old)->lock_version])->assertSessionHasNoErrors();
        $this->addLine($old, ['description' => 'Ek', 'unit_price' => '100'])->assertSessionHasNoErrors();
        $this->send("servisler/{$old->uuid}/revizyon/tamamla", ['lock_version' => $this->reload($old)->lock_version])->assertSessionHasNoErrors();
        $row = $this->rows($this->report('alacak', '2027-04-15'), 'Borçlu müşteriler')['Ayşe Borçlu'];
        $this->assertSame(['500.00', '950.00', '1450.00'], [$row['d60'], $row['older'], $row['total']]);

        // Fazla ödeme: borçlu listesinden çıkar, alacaklıya geçer. İade sonrası tahsilat iptal edilirse iade de borç olur.
        $this->collect($account, '2000')->assertSessionHasNoErrors();
        $result = $this->report('alacak', '2027-04-15');
        $this->assertSame([[], '550.00'], [$this->rows($result, 'Borçlu müşteriler'), $this->rows($result, 'Bizden alacaklı müşteriler')['Ayşe Borçlu']['total']]);
        $this->send("cari/hesaplar/{$account->code}/iade", ['amount' => '550', 'cash_account_id' => $this->cashAccount()->id, 'description' => 'Fazla', 'idempotency_key' => (string) Str::uuid7()])->assertSessionHasNoErrors();
        $payment = $this->db(fn () => Payment::query()->where('amount', '2000')->sole());
        $this->send("kasa/{$this->cashAccount()->id}/hareket", ['type' => 'other_in', 'amount' => '5000', 'description' => 'Sermaye', 'idempotency_key' => (string) Str::uuid7()])->assertSessionHasNoErrors();
        $this->send("cari/tahsilatlar/{$payment->uuid}/iptal", ['reason' => 'Karşılıksız'])->assertSessionHasNoErrors();
        $row = $this->rows($this->report('alacak', '2027-04-15'), 'Borçlu müşteriler')['Ayşe Borçlu'];
        $this->assertSame(['2000.00', $this->balanceOf($old)], [$row['total'], $row['total']]);
        // İade önce servise bağlı olmayan 150 TL'den düşülür; karşılığı kalmayan 400 TL bugünkü borçtur.
        $this->assertSame(['400.00', '500.00', '1100.00'], [$row['d30'], $row['d60'], $row['older']]);
        $this->assertBooksBalance();
    }

    public function test_supplier_debts_are_grouped_by_due_date(): void
    {
        $this->travelTo(Carbon::parse('2027-05-20 10:00', 'Europe/Istanbul')->utc());
        $this->bootAccounting('raporborc');
        $this->product('PRC');
        $this->send('stok/tedarikciler', ['company_name' => 'Yedek Parça AŞ'])->assertSessionHasNoErrors();

        // KDV %20: 120, 240, 360, 480.
        foreach ([['F-1', '100', '2027-04-01'], ['F-2', '200', '2027-05-10'], ['F-3', '300', '2027-05-20'], ['F-4', '400', null]] as [$no, $price, $due]) {
            $this->purchase($no, $price, $due);
        }

        $row = $this->rows($this->report('tedarikci', '2027-05-20'), 'Borçlu olduğumuz tedarikçiler')['Yedek Parça AŞ'];
        $this->assertSame(['120.00', '240.00', '360.00', '480.00', '1200.00'], [$row['late'], $row['late30'], $row['upcoming'], $row['none'], $row['total']]);

        // 150 ödeme önce en eski borcu (F-1, 120) kapatır, kalan 30 vadesi yazılmamış 1 Nisan alışından düşer.
        $account = $this->db(fn () => CurrentAccount::query()->whereNotNull('supplier_id')->sole());
        $this->send("cari/hesaplar/{$account->code}/odeme", ['amount' => '150', 'cash_account_id' => $this->cashAccount(CashAccountType::Bank, 'Banka')->id, 'method' => 'transfer', 'idempotency_key' => (string) Str::uuid7()])->assertSessionHasNoErrors();
        $result = $this->report('tedarikci', '2027-05-20');
        $row = $this->rows($result, 'Borçlu olduğumuz tedarikçiler')['Yedek Parça AŞ'];
        $this->assertSame(['0.00', '450.00', '240.00', '1050.00', '240.00'], [$row['late'], $row['none'], $row['late30'], $row['total'], $this->card($result, 'Vadesi geçmiş')]);
        $this->assertBooksBalance();
    }

    private function purchase(string $no, string $price, ?string $due): void
    {
        [$supplierId, $warehouseId] = $this->db(fn () => [Supplier::query()->value('id'), Warehouse::query()->where('is_default', true)->value('id')]);
        $this->send('stok/alislar', array_filter([
            'supplier_id' => $supplierId, 'warehouse_id' => $warehouseId, 'invoice_no' => $no, 'invoice_date' => '2027-04-01', 'due_date' => $due,
            'items' => [['product_code' => 'PRC', 'quantity' => '1', 'unit_price' => $price]],
        ]))->assertSessionHasNoErrors();
        $invoice = $this->db(fn () => PurchaseInvoice::query()->where('invoice_no', $no)->sole());
        $this->send("stok/alislar/{$invoice->uuid}/kesinlestir")->assertSessionHasNoErrors();
    }
}
