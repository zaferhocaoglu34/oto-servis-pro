<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Enums\CashAccountType;
use App\Modules\Accounting\Models\AccountTransaction;
use App\Modules\Accounting\Models\CashAccount;
use App\Modules\Accounting\Models\CashMovement;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Core\Models\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\InteractsWithAccounting;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/** Tahsilat, iade, iptal, elle cari kaydı, kasa hesapları, transfer ve gider (Aşama 8). */
class PaymentTest extends TestCase
{
    use InteractsWithAccounting;
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAccounting('tahsilat');
    }

    public function test_collection_is_recorded_once_per_form_and_cancel_restores_both_ledgers(): void
    {
        $order = $this->closedService('1000');
        $account = $this->accountOf($order);
        $kasa = $this->cashAccount();
        $key = (string) Str::uuid7();

        $this->collect($account, '1.250,50', ['idempotency_key' => $key])->assertSessionHasNoErrors();
        $this->collect($account, '1.250,50', ['idempotency_key' => $key])->assertSessionHasNoErrors();
        $payment = $this->db(fn () => Payment::query()->sole());
        $this->assertSame('T'.now('Europe/Istanbul')->year.'-000001', $payment->payment_no);
        $this->assertSame(['in', 'cash', '1250.50', 'completed'], [$payment->direction->value, $payment->method->value, $payment->amount, $payment->status->value]);
        $this->assertSame(['-250.50', '1250.50'], [$this->balanceOf($order), $this->cashBalance($kasa)], 'Fazla ödeme alacak olarak kalır.');
        // Aynı form anahtarı farklı tutarla kullanılamaz.
        $this->collect($account, '5', ['idempotency_key' => $key])->assertSessionHasErrors();

        $this->open("cari/tahsilatlar/{$payment->uuid}/makbuz")->assertOk()->assertSee('1.250,50')->assertSee($payment->payment_no);
        // Kasa defteri değiştirilemez; ad oraya yazılmaz ki KVKK anonimleştirmesinden sonra kalmasın. Ekran adı cariden okur.
        $this->assertStringNotContainsString('Borçlu', (string) $this->db(fn () => CashMovement::query()->sole()->description));
        $this->open("kasa/{$kasa->id}")->assertOk()->assertSee('Ayşe Borçlu');

        $this->loginAs('danisman', ['servis_danismani']);
        $this->send("cari/tahsilatlar/{$payment->uuid}/iptal", ['reason' => 'x'])->assertForbidden();
        $this->loginAs('muhasebeci', ['muhasebe']);
        $this->send("cari/tahsilatlar/{$payment->uuid}/iptal")->assertSessionHasErrors('reason');
        $this->send("cari/tahsilatlar/{$payment->uuid}/iptal", ['reason' => 'Yanlış müşteri'])->assertSessionHasNoErrors();
        $this->send("cari/tahsilatlar/{$payment->uuid}/iptal", ['reason' => 'Yanlış müşteri'])->assertSessionHasErrors();
        $this->assertSame(['1000.00', '0.00'], [$this->balanceOf($order), $this->cashBalance($kasa)]);
        $this->assertSame([3, 2], $this->db(fn () => [AccountTransaction::query()->count(), CashMovement::query()->count()]));
        $this->open("cari/tahsilatlar/{$payment->uuid}/makbuz")->assertOk()->assertSee('İPTAL');
        $this->assertBooksBalance();
    }

    public function test_method_follows_the_account_and_dates_are_restricted(): void
    {
        $order = $this->closedService('500');
        $account = $this->accountOf($order);
        $pos = $this->cashAccount(CashAccountType::Pos, 'Banka POS');
        $bank = $this->cashAccount(CashAccountType::Bank, 'Ziraat');
        $yesterday = now('Europe/Istanbul')->subDay()->toDateString();

        $this->loginAs('danisman', ['servis_danismani']);
        $this->collect($account, '100', ['cash_account_id' => $pos->id])->assertSessionHasNoErrors();
        $this->collect($account, '100', ['cash_account_id' => $bank->id])->assertSessionHasNoErrors();
        $this->assertSame(['card', 'transfer'], $this->db(fn () => Payment::query()->orderBy('id')->pluck('method')->map->value->all()));
        $this->collect($account, '1', ['paid_at' => $yesterday])->assertSessionHasErrors('paid_at');
        $this->collect($account, '1', ['paid_at' => now('Europe/Istanbul')->addDay()->toDateString()])->assertSessionHasErrors('paid_at');
        foreach (['0', '-5', 'abc', '1,234'] as $bad) {
            $this->collect($account, $bad)->assertSessionHasErrors('amount');
        }

        $this->loginAs('muhasebeci', ['muhasebe']);
        $this->collect($account, '1', ['paid_at' => $yesterday])->assertSessionHasNoErrors();
        $this->assertSame($yesterday, $this->db(fn () => Payment::query()->latest('id')->first()->paid_at->timezone('Europe/Istanbul')->toDateString()));
        $this->assertBooksBalance();
    }

    public function test_refund_needs_credit_and_cash_never_goes_negative_except_by_cancelling(): void
    {
        $order = $this->closedService('100');
        $account = $this->accountOf($order);
        $kasa = $this->cashAccount();
        $this->collect($account, '400')->assertSessionHasNoErrors();
        $refund = fn (string $amount) => $this->send("cari/hesaplar/{$account->code}/iade", ['amount' => $amount, 'cash_account_id' => $kasa->id, 'description' => 'Fazla ödeme', 'idempotency_key' => (string) Str::uuid7()]);

        $refund('300,01')->assertSessionHasErrors('amount');
        $refund('300')->assertSessionHasNoErrors();
        $this->assertSame(['0.00', '100.00'], [$this->balanceOf($order), $this->cashBalance($kasa)]);

        $entry = fn (string $type, string $amount) => $this->send("kasa/{$kasa->id}/hareket", ['type' => $type, 'amount' => $amount, 'description' => 'Kırtasiye', 'idempotency_key' => (string) Str::uuid7()]);
        $entry('expense', '100,01')->assertSessionHasErrors('amount');
        $entry('expense', '60')->assertSessionHasNoErrors();
        $this->send("kasa/{$kasa->id}/hareket", ['type' => 'expense', 'amount' => '1', 'idempotency_key' => (string) Str::uuid7()])->assertSessionHasErrors('description');

        // Yanlış tahsilat, kasa eksiye düşse bile iptal edilir.
        $payment = $this->db(fn () => Payment::query()->where('direction', 'in')->sole());
        $this->send("cari/tahsilatlar/{$payment->uuid}/iptal", ['reason' => 'Yanlış kayıt'])->assertSessionHasNoErrors();
        $this->assertSame('-360.00', $this->cashBalance($kasa));
        $this->assertBooksBalance();
    }

    public function test_transfer_moves_money_with_commission_and_can_be_reversed(): void
    {
        $order = $this->closedService('1000');
        $pos = $this->cashAccount(CashAccountType::Pos, 'POS');
        $bank = $this->cashAccount(CashAccountType::Bank, 'Banka');
        $this->collect($this->accountOf($order), '1000', ['cash_account_id' => $pos->id])->assertSessionHasNoErrors();
        $data = ['from_id' => $pos->id, 'to_id' => $bank->id, 'amount' => '980', 'commission' => '20', 'idempotency_key' => (string) Str::uuid7()];

        $this->send('kasa/transfer', ['to_id' => $pos->id] + $data)->assertSessionHasErrors('to_id');
        $this->send('kasa/transfer', $data)->assertSessionHasNoErrors();
        $this->send('kasa/transfer', $data)->assertSessionHasNoErrors();
        $this->assertSame(['0.00', '980.00'], [$this->cashBalance($pos), $this->cashBalance($bank)]);

        $in = $this->db(fn () => CashMovement::query()->where('movement_type', 'transfer_in')->sole());
        $this->send("kasa/{$bank->id}/hareketler/{$in->id}/ters", ['reason' => 'Yanlış tutar'])->assertSessionHasNoErrors();
        $this->assertSame(['980.00', '0.00'], [$this->cashBalance($pos), $this->cashBalance($bank)], 'Transferin iki ayağı birlikte geri alınır; komisyon ayrı giderdir.');
        $this->send("kasa/{$bank->id}/hareketler/{$in->id}/ters", ['reason' => 'x'])->assertSessionHasErrors();
        // Tahsilatın kasa hareketi buradan değil, tahsilat iptaliyle geri alınır.
        $collection = $this->db(fn () => CashMovement::query()->where('movement_type', 'collection')->sole());
        $this->send("kasa/{$pos->id}/hareketler/{$collection->id}/ters", ['reason' => 'x'])->assertSessionHasErrors();
        $this->open("kasa/{$pos->id}")->assertOk()->assertSee('980,00');
        $this->assertBooksBalance();
    }

    public function test_manual_entries_and_statement_run_in_transaction_date_order(): void
    {
        $order = $this->closedService('100');
        $account = $this->accountOf($order);
        $url = "cari/hesaplar/{$account->code}";
        $day = fn (int $ago) => now('Europe/Istanbul')->subDays($ago)->toDateString();
        $manual = ['side' => 'debit', 'kind' => 'opening', 'amount' => '500', 'date' => $day(40), 'idempotency_key' => (string) Str::uuid7()];

        $this->send("{$url}/kayit", $manual)->assertSessionHasErrors('description');
        $this->send("{$url}/kayit", $manual + ['description' => 'Defterden devir'])->assertSessionHasNoErrors();
        $this->send("{$url}/kayit", $manual + ['description' => 'Defterden devir'])->assertSessionHasNoErrors();
        $this->send("{$url}/kayit", ['side' => 'credit', 'kind' => 'manual', 'amount' => '50', 'date' => $day(10), 'description' => 'Düzeltme', 'idempotency_key' => (string) Str::uuid7()])->assertSessionHasNoErrors();
        $this->assertSame('550.00', $this->balanceOf($order));

        // 40 gün önceki devir sonradan girilse de ekstrede önce gelir: 500 → 450 → 550.
        $this->open("{$url}?bas={$day(60)}&bit={$day(0)}")->assertOk()->assertSeeInOrder(['Defterden devir', '500,00 TL', 'Düzeltme', '450,00 TL', '550,00 TL']);
        // Aralık öncesi hareketler devreden bakiyededir.
        $this->open("{$url}?bas={$day(20)}&bit={$day(5)}")->assertOk()->assertSeeInOrder(['Devreden bakiye', '500,00 TL', 'Düzeltme', '450,00 TL'])->assertDontSee('Defterden devir');

        $opening = $this->db(fn () => AccountTransaction::query()->where('transaction_type', 'opening')->sole());
        $this->send("{$url}/hareketler/{$opening->id}/ters", ['reason' => 'Yanlış tutar'])->assertSessionHasNoErrors();
        $this->send("{$url}/hareketler/{$opening->id}/ters", ['reason' => 'Yanlış tutar'])->assertSessionHasErrors();
        $debt = $this->db(fn () => AccountTransaction::query()->where('source_type', 'service_order')->sole());
        $this->send("{$url}/hareketler/{$debt->id}/ters", ['reason' => 'x'])->assertSessionHasErrors();
        $this->assertSame('50.00', $this->balanceOf($order));

        $this->send("{$url}/risk-limiti", ['risk_limit' => '2.500,00'], 'put')->assertSessionHasNoErrors();
        $this->assertSame('2500.00', $this->accountOf($order)->risk_limit);
        $this->send("{$url}/risk-limiti", ['risk_limit' => ''], 'put')->assertSessionHasNoErrors();
        $this->assertNull($this->accountOf($order)->risk_limit);
        $this->assertBooksBalance();
    }

    public function test_same_day_cash_above_the_legal_limit_warns_but_does_not_block(): void
    {
        $order = $this->closedService('50000');
        $account = $this->accountOf($order);
        $this->collect($account, '30000')->assertSessionHasNoErrors()->assertSessionMissing('warning');
        $this->collect($account, '0,01')->assertSessionHasNoErrors()->assertSessionHas('warning');
        $this->assertSame('30000.01', $this->cashBalance($this->cashAccount()));
    }

    public function test_cash_accounts_are_managed_by_branch_and_only_own_branch_accounts_can_be_used(): void
    {
        $branch = $this->db(fn () => Branch::query()->create(['code' => 'ANK', 'name' => 'Ankara', 'is_default' => false, 'is_active' => true]));
        $this->send('kasa', ['branch_id' => $branch->id, 'account_type' => 'bank', 'name' => 'Ankara banka', 'bank_name' => 'Ziraat', 'iban' => 'TR33 0006 1005 1978 6457 8413 26'])->assertSessionHasNoErrors();
        $this->send('kasa', ['branch_id' => $branch->id, 'account_type' => 'bank', 'name' => 'Hatalı', 'iban' => 'TR00'])->assertSessionHasErrors('iban');
        $foreign = $this->db(fn () => CashAccount::query()->where('name', 'Ankara banka')->sole());
        $this->assertSame('TR330006100519786457841326', $foreign->iban);
        $order = $this->closedService('100');
        $account = $this->accountOf($order);

        $this->loginAs('danisman', ['servis_danismani']);
        $this->collect($account, '10', ['cash_account_id' => $foreign->id])->assertSessionHasErrors('cash_account_id');
        $this->open("cari/hesaplar/{$account->code}")->assertOk()->assertSee('Merkez kasa')->assertDontSee('Ankara banka');
        $this->open('kasa')->assertForbidden();

        $this->loginAs('muhasebeci', ['muhasebe']);
        $this->open('kasa')->assertOk()->assertSee('Merkez kasa')->assertDontSee('Ankara banka');
        $this->open("kasa/{$foreign->id}")->assertNotFound();
        $this->send("kasa/{$foreign->id}/hareket", ['type' => 'other_in', 'amount' => '1', 'description' => 'x', 'idempotency_key' => (string) Str::uuid7()])->assertNotFound();

        $this->post($this->panelUrl($this->tenant, 'cikis'));
        $this->loginOwner();
        $this->send("kasa/{$foreign->id}", ['name' => 'Ankara vadesiz', 'is_active' => '0'], 'put')->assertSessionHasNoErrors();
        $this->collect($account, '10', ['cash_account_id' => $foreign->id])->assertSessionHasErrors('cash_account_id');
        $this->cashAccount(CashAccountType::Bank, 'Ziraat');
        // Transfer formu iki etkin hesapla çıkar; tutar ve açıklama yazılabilir alan olmalı, hesap listesi değil.
        $this->open('kasa')->assertOk()->assertSee('Ankara vadesiz')->assertSee('id="transfer_amount" name="amount" type="text"', false)->assertSee('id="account_name" name="name" type="text"', false);
    }

    public function test_technician_and_warehouse_roles_cannot_reach_accounting(): void
    {
        $order = $this->closedService('100');
        $account = $this->accountOf($order);
        $this->loginAs('depocu', ['depo']);
        $this->open('cari')->assertForbidden();
        $this->open("cari/hesaplar/{$account->code}")->assertForbidden();
        $this->collect($account, '1')->assertForbidden();
        $this->loginAs('danisman', ['servis_danismani']);
        $this->open('cari')->assertOk()->assertSee('Ayşe Borçlu')->assertDontSee('Tedarikçiler');
        foreach (['iade', 'odeme', 'kayit'] as $path) {
            $this->send("cari/hesaplar/{$account->code}/{$path}", ['amount' => '1'])->assertForbidden();
        }
        $this->send("cari/hesaplar/{$account->code}/risk-limiti", ['risk_limit' => '1'], 'put')->assertForbidden();
        $this->send('kasa/transfer')->assertForbidden();
    }
}
