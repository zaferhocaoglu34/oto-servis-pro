<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Enums\CashAccountType;
use App\Modules\Accounting\Models\AccountTransaction;
use App\Modules\Accounting\Models\CurrentAccount;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Inventory\Models\PurchaseInvoice;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\Support\InteractsWithAccounting;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/** Tedarikçi carisi: alışın borca dönmesi, iptali, ödeme ve eski alışların aktarımı (Aşama 8). */
class SupplierAccountTest extends TestCase
{
    use InteractsWithAccounting;
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAccounting('tedarik');
        $this->product('PRC');
        $this->send('stok/tedarikciler', ['company_name' => 'Yedek Parça AŞ'])->assertSessionHasNoErrors();
    }

    public function test_posting_a_purchase_creates_supplier_debt_payment_reduces_it_and_cancel_reverses(): void
    {
        $account = $this->supplierAccount();
        $this->assertSame('Yedek Parça AŞ', $account->name);
        $invoice = $this->purchase('F-1', '1000');
        $this->assertSame('0.00', $this->supplierAccount()->balance, 'Taslak borç yazmaz.');
        $this->send("stok/alislar/{$invoice->uuid}/kesinlestir")->assertSessionHasNoErrors();
        $this->assertSame('-1200.00', $this->supplierAccount()->balance);

        $bank = $this->cashAccount(CashAccountType::Bank, 'Ziraat');
        $this->send("cari/hesaplar/{$account->code}/odeme", ['amount' => '200', 'cash_account_id' => $bank->id, 'method' => 'transfer', 'idempotency_key' => (string) Str::uuid7()])->assertSessionHasNoErrors();
        $this->assertSame(['-1000.00', '-200.00'], [$this->supplierAccount()->balance, $this->cashBalance($bank)], 'Banka eksiye düşebilir.');
        $this->send("cari/hesaplar/{$account->code}/odeme", ['amount' => '1', 'cash_account_id' => $this->cashAccount()->id, 'idempotency_key' => (string) Str::uuid7()])->assertSessionHasErrors('amount');
        $this->send("cari/hesaplar/{$account->code}/tahsilat", ['amount' => '1', 'cash_account_id' => $bank->id, 'idempotency_key' => (string) Str::uuid7()])->assertSessionHasErrors();

        $this->send("stok/alislar/{$invoice->uuid}/iptal", ['reason' => 'İade edildi'])->assertSessionHasNoErrors();
        $this->assertSame('200.00', $this->supplierAccount()->balance);
        $payment = $this->db(fn () => Payment::query()->sole());
        $this->send("cari/tahsilatlar/{$payment->uuid}/iptal", ['reason' => 'Yanlış'])->assertSessionHasNoErrors();
        $this->assertSame(['0.00', '0.00'], [$this->supplierAccount()->balance, $this->cashBalance($bank)]);

        $supplier = $this->db(fn () => Supplier::query()->sole());
        $this->send("stok/tedarikciler/{$supplier->uuid}", [], 'delete')->assertSessionHasErrors();
        $this->assertBooksBalance();
    }

    public function test_supplier_accounts_follow_the_card_and_need_cost_permission(): void
    {
        $account = $this->supplierAccount();
        $supplier = $this->db(fn () => Supplier::query()->sole());
        $this->send("stok/tedarikciler/{$supplier->uuid}", ['company_name' => 'Yeni Ünvan AŞ'], 'put')->assertSessionHasNoErrors();
        $this->assertSame('Yeni Ünvan AŞ', $this->supplierAccount()->name);
        $this->open('cari?tur=supplier')->assertOk()->assertSee('Yeni Ünvan AŞ');
        $this->open("cari/hesaplar/{$account->code}")->assertOk()->assertSee('Ödeme yap');

        $this->loginAs('danisman', ['servis_danismani']);
        $this->open('cari?tur=supplier')->assertForbidden();
        $this->open("cari/hesaplar/{$account->code}")->assertForbidden();
        $this->post($this->panelUrl($this->tenant, 'cikis'));
        $this->loginOwner();

        // Hareketi olan tedarikçi silinemez, hareketi olmayan silinince carisi pasifleşir.
        $this->send("cari/hesaplar/{$account->code}/kayit", ['side' => 'credit', 'kind' => 'opening', 'amount' => '10', 'description' => 'Devir', 'date' => now('Europe/Istanbul')->toDateString(), 'idempotency_key' => (string) Str::uuid7()])->assertSessionHasNoErrors();
        $this->send("stok/tedarikciler/{$supplier->uuid}", [], 'delete')->assertSessionHasErrors();
        $this->send('stok/tedarikciler', ['company_name' => 'Boş Tedarikçi'])->assertSessionHasNoErrors();
        $empty = $this->db(fn () => Supplier::query()->latest('id')->first());
        $this->send("stok/tedarikciler/{$empty->uuid}", [], 'delete')->assertSessionHasNoErrors();
        $this->assertFalse($this->db(fn () => CurrentAccount::query()->where('supplier_id', $empty->id)->sole()->is_active));
        $this->assertBooksBalance();
    }

    public function test_backfill_opens_accounts_and_moves_posted_purchases_once(): void
    {
        // Aşama 8 öncesi durum: tedarikçinin carisi yok, faturalar cariye yazılmamış.
        $posted = $this->purchase('ESKI-1', '1000');
        $cancelled = $this->purchase('ESKI-2', '500');
        $this->purchase('ESKI-3', '700');
        $this->db(function () use ($posted, $cancelled): void {
            CurrentAccount::query()->whereNotNull('supplier_id')->delete();
            PurchaseInvoice::query()->whereKey($posted->id)->update(['status' => 'posted', 'posted_at' => now()->subMonth()]);
            PurchaseInvoice::query()->whereKey($cancelled->id)->update(['status' => 'cancelled']);
        });

        $this->assertSame(0, Artisan::call('tenant:backfill-suppliers', ['--all' => true]), Artisan::output());
        $this->assertSame('-1200.00', $this->supplierAccount()->balance);
        $this->assertSame(0, Artisan::call('tenant:backfill-suppliers', ['tenants' => [$this->tenant->code]]));
        $this->assertSame([1, 1], $this->db(fn () => [AccountTransaction::query()->count(), CurrentAccount::query()->whereNotNull('supplier_id')->count()]));
        $this->db(function () use ($posted): void {
            $row = AccountTransaction::query()->sole();
            $this->assertSame([$posted->invoice_date->toDateString(), $posted->id], [$row->transaction_date->timezone('Europe/Istanbul')->toDateString(), $row->source_id]);
        });

        // Aktarılmış fatura iptal edilince borç geri döner.
        $this->send("stok/alislar/{$posted->uuid}/iptal", ['reason' => 'x'])->assertSessionHasNoErrors();
        $this->assertSame('0.00', $this->supplierAccount()->balance);
        $this->assertSame(0, Artisan::call('tenant:backfill-suppliers', ['--all' => true]));
        $this->assertSame('0.00', $this->supplierAccount()->balance);
        $this->assertBooksBalance();
    }

    private function supplierAccount(): CurrentAccount
    {
        return $this->db(fn () => CurrentAccount::query()->whereNotNull('supplier_id')->orderBy('id')->firstOrFail());
    }

    private function purchase(string $no, string $price): PurchaseInvoice
    {
        [$supplierId, $warehouseId] = $this->db(fn () => [Supplier::query()->value('id'), Warehouse::query()->where('is_default', true)->value('id')]);
        $this->send('stok/alislar', [
            'supplier_id' => $supplierId, 'warehouse_id' => $warehouseId, 'invoice_no' => $no, 'invoice_date' => now('Europe/Istanbul')->subDays(3)->toDateString(),
            'items' => [['product_code' => 'PRC', 'quantity' => '1', 'unit_price' => $price]],
        ])->assertSessionHasNoErrors();

        return $this->db(fn () => PurchaseInvoice::query()->where('invoice_no', $no)->sole());
    }
}
