<?php

namespace Tests\Isolation;

use App\Modules\Accounting\Enums\CashAccountType;
use App\Modules\Accounting\Models\CashAccount;
use App\Modules\Accounting\Models\CurrentAccount;
use App\Modules\Accounting\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithAccounting;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/**
 * Cari ve kasada işletme izolasyonu (Aşama 8): A'nın cari hesabı, tahsilatı, kasası ve servis dökümü B'de açılmaz
 * ve değiştirilemez; B'nin aynı numaralı kayıtları kendi kayıtlarıdır.
 */
class AccountingIsolationTest extends TestCase
{
    use InteractsWithAccounting;
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    public function test_accounts_payments_and_cash_of_tenant_a_never_open_or_change_on_tenant_b(): void
    {
        $this->bootAccounting('cariizoa');
        $a = $this->tenant;
        $order = $this->closedService('1000');
        $account = $this->accountOf($order);
        $kasa = $this->cashAccount();
        $bank = $this->cashAccount(CashAccountType::Bank, 'A bankası');
        $this->collect($account, '250', ['cash_account_id' => $kasa->id])->assertSessionHasNoErrors();
        $payment = $this->db(fn () => Payment::query()->sole());
        $this->post($this->panelUrl($a, 'cikis'));

        // B'nin carisi ve kasası henüz yok: A'nın adresleri 404 döner.
        $this->bootAccounting('cariizob');
        $b = $this->tenant;
        $this->open("cari/hesaplar/{$account->code}")->assertNotFound();
        $this->collect($account, '1', ['cash_account_id' => $kasa->id])->assertNotFound();
        foreach (['iade', 'odeme', 'kayit'] as $path) {
            $this->send("cari/hesaplar/{$account->code}/{$path}", ['amount' => '1'])->assertNotFound();
        }
        $this->send("cari/hesaplar/{$account->code}/risk-limiti", ['risk_limit' => '1'], 'put')->assertNotFound();
        $this->open("cari/tahsilatlar/{$payment->uuid}/makbuz")->assertNotFound();
        $this->send("cari/tahsilatlar/{$payment->uuid}/iptal", ['reason' => 'x'])->assertNotFound();
        $this->open("kasa/{$bank->id}")->assertNotFound();
        $this->send("kasa/{$bank->id}/hareket", ['type' => 'other_in', 'amount' => '1', 'description' => 'x'])->assertNotFound();
        $this->open("servisler/{$order->uuid}/dokum")->assertNotFound();
        foreach (['kapat', 'revizyon', 'revizyon/tamamla', 'indirim'] as $path) {
            $this->send("servisler/{$order->uuid}/{$path}", ['lock_version' => 1, 'reason' => 'x', 'clear' => '1'])->assertNotFound();
        }

        // B'nin aynı kodlu carisi kendi müşterisidir; işlem yalnız B'de kalır, numara baştan başlar.
        $own = $this->accountOf($this->closedService('70'));
        $this->assertSame($account->code, $own->code);
        $this->cashAccount();
        $this->collect($own, '70')->assertSessionHasNoErrors();
        $this->open('cari')->assertOk()->assertDontSee('750,00');
        $this->open('kasa')->assertOk()->assertDontSee('A bankası');
        $this->open("cari/hesaplar/{$own->code}")->assertOk()->assertDontSee('1.000,00');
        $this->assertSame($payment->payment_no, $this->db(fn () => Payment::query()->sole()->payment_no));
        $this->assertBooksBalance();

        $this->tenant = $a;
        $this->assertSame(['750.00', '250.00'], [$this->db(fn () => CurrentAccount::query()->findOrFail($account->id)->balance), $this->db(fn () => CashAccount::query()->findOrFail($kasa->id)->balance)]);
        $this->assertBooksBalance();
        $this->assertNotSame($a->id, $b->id);
    }
}
