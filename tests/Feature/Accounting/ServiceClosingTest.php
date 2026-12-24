<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Models\AccountTransaction;
use App\Modules\Accounting\Models\CurrentAccount;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Core\Models\Role;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\ProductStock;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Service\Models\ServiceOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\InteractsWithAccounting;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/** Servis kapanışı, geri alma, iptal, teslim kuralı ve teslim sonrası revizyon (Aşama 8). */
class ServiceClosingTest extends TestCase
{
    use InteractsWithAccounting;
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAccounting('kapanis');
    }

    public function test_closing_writes_one_debt_and_reopening_reverses_it(): void
    {
        $order = $this->closedService('1500');
        $this->assertTrue($order->is_locked);
        $this->assertNotNull($this->db(fn () => $order->closed_at));
        $this->assertSame('1500.00', $this->balanceOf($order));
        $debt = $this->db(fn () => AccountTransaction::query()->sole());
        $this->assertSame(['1500.00', '0.00', 'service_order', $order->id], [$debt->debit, $debt->credit, $debt->source_type, $debt->source_id]);

        $this->move($order, 'in_progress')->assertSessionHasErrors('reason');
        $this->move($order, 'in_progress', ['reason' => 'Ek iş çıktı'])->assertSessionHasNoErrors();
        $order = $this->reload($order);
        $this->assertSame([false, null, null], $this->db(fn () => [$order->is_locked, $order->closed_at, $order->completed_at]));
        $this->assertSame('0.00', $this->balanceOf($order));

        $this->addLine($order, ['description' => 'Ek iş', 'unit_price' => '250'])->assertSessionHasNoErrors();
        $this->move($order, 'ready')->assertSessionHasErrors('service');
        $this->send("servisler/{$order->uuid}/satirlar/{$this->reload($order)->items->last()->id}", [], 'delete')->assertSessionHasNoErrors();
        $this->priceLine($order, $order->items->first(), ['unit_price' => '1750'])->assertSessionHasNoErrors();
        $this->move($order, 'ready')->assertSessionHasNoErrors();
        $this->assertSame('1750.00', $this->balanceOf($order));
        $this->assertSame(3, $this->db(fn () => AccountTransaction::query()->count()));

        $this->move($order, 'cancelled', ['reason' => 'Vazgeçildi'])->assertSessionHasNoErrors();
        $this->assertSame('0.00', $this->balanceOf($order));
        $this->assertBooksBalance();
    }

    public function test_zero_priced_lines_need_confirmation_and_zero_total_writes_no_debt(): void
    {
        $order = $this->newService();
        $this->addLine($order, ['description' => 'Garanti işi'])->assertSessionHasNoErrors();
        $this->move($order, 'in_progress')->assertSessionHasNoErrors();
        $this->move($order, 'ready')->assertSessionHasErrors('confirm_zero_price');
        $this->move($order, 'ready', ['confirm_zero_price' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->db(fn () => AccountTransaction::query()->count()));
        $this->deliver($order)->assertSessionHasNoErrors();
        $this->assertBooksBalance();
    }

    public function test_closing_is_rejected_when_the_amount_on_screen_is_stale(): void
    {
        $order = $this->newService();
        $this->addLine($order, ['description' => 'İş', 'unit_price' => '100'])->assertSessionHasNoErrors();
        $this->move($order, 'in_progress')->assertSessionHasNoErrors();
        $this->move($order, 'ready', ['expected_total' => '90.00'])->assertSessionHasErrors('service');
        $this->move($order, 'ready', ['expected_total' => '100.00'])->assertSessionHasNoErrors();
    }

    public function test_deposit_and_payment_at_delivery_are_saved_together(): void
    {
        $order = $this->newService();
        $this->addLine($order, ['description' => 'Motor', 'unit_price' => '1000'])->assertSessionHasNoErrors();
        $this->collect($this->accountOf($order), '300', ['service_order_id' => $order->id])->assertSessionHasNoErrors();
        $this->assertSame('-300.00', $this->balanceOf($order), 'Kapora müşterinin alacağıdır.');
        $this->move($order, 'in_progress')->assertSessionHasNoErrors();
        $this->move($order, 'ready')->assertSessionHasNoErrors();
        $this->assertSame('700.00', $this->balanceOf($order));

        $this->loginAs('danisman', ['servis_danismani']);
        $kasa = $this->cashAccount();
        $payment = ['collection_amount' => '700', 'collection_cash_account_id' => $kasa->id, 'collection_key' => (string) Str::uuid7()];
        // Teslim reddedilirse tahsilat da yazılmaz.
        $this->deliver($order, ['delivery_km' => 10] + $payment)->assertSessionHasErrors('delivery_km');
        $this->assertSame(1, $this->db(fn () => Payment::query()->count()));

        $this->deliver($order, $payment)->assertSessionHasNoErrors();
        $this->assertSame(ServiceStatus::Delivered, $this->reload($order)->status);
        $this->assertSame(['0.00', '1000.00'], [$this->balanceOf($order), $this->cashBalance($kasa)]);
        $this->assertBooksBalance();
    }

    public function test_delivery_with_debt_needs_permission_and_risk_limit_is_enforced(): void
    {
        $order = $this->closedService('1000');
        $account = $this->accountOf($order);

        $this->db(function (): void {
            $role = Role::query()->where('name', 'servis_danismani')->sole();
            $role->revokePermissionTo('servis.acik_bakiyeli_teslim');
        });
        $this->loginAs('danisman', ['servis_danismani']);
        $this->deliver($order)->assertSessionHasErrors('service');

        $this->db(fn () => Role::query()->where('name', 'servis_danismani')->sole()->givePermissionTo('servis.acik_bakiyeli_teslim'));
        $this->db(fn () => CurrentAccount::query()->whereKey($account->id)->update(['risk_limit' => '999.99']));
        $this->deliver($order)->assertSessionHasErrors('service');
        $this->assertSame(ServiceStatus::Ready, $this->reload($order)->status);

        // Sınır tam borç kadarsa teslim edilir.
        $this->db(fn () => CurrentAccount::query()->whereKey($account->id)->update(['risk_limit' => '1000']));
        $this->deliver($order)->assertSessionHasNoErrors();

        // Başka servisin ödemesi tamamsa eski borç teslimi engellemez.
        $this->db(fn () => CurrentAccount::query()->whereKey($account->id)->update(['risk_limit' => '0']));
        $second = $this->closedService('200', '34 CAR 02', $this->db(fn () => Customer::query()->findOrFail($order->customer_id)));
        $this->deliver($second)->assertSessionHasErrors('service');
        $this->collect($account, '200', ['service_order_id' => $second->id])->assertSessionHasNoErrors();
        $this->deliver($second)->assertSessionHasNoErrors();

        // Sınırı aşan borçla teslim yalnız sahip/yöneticide.
        $third = $this->closedService('50', '34 CAR 03', $this->db(fn () => Customer::query()->findOrFail($order->customer_id)));
        $this->deliver($third)->assertSessionHasErrors('service');
        $this->post($this->panelUrl($this->tenant, 'cikis'));
        $this->loginOwner();
        $this->deliver($third)->assertSessionHasNoErrors();
        $this->assertBooksBalance();
    }

    public function test_revision_reposts_the_debt_only_when_the_total_changes(): void
    {
        $product = $this->product('FLT', ['sale_price' => '100', 'price_includes_vat' => '1']);
        $order = $this->closedService('1000');
        $this->collect($this->accountOf($order), '1000', ['service_order_id' => $order->id])->assertSessionHasNoErrors();
        $this->deliver($order)->assertSessionHasNoErrors();

        $this->loginAs('danisman', ['servis_danismani']);
        $this->send("servisler/{$order->uuid}/revizyon", ['reason' => 'x', 'lock_version' => $this->reload($order)->lock_version])->assertForbidden();
        $this->loginAs('yonetici', ['isletme_yoneticisi']);
        $this->send("servisler/{$order->uuid}/revizyon", ['lock_version' => $this->reload($order)->lock_version])->assertSessionHasErrors('reason');
        $this->revise($order);
        $this->assertSame(1, $this->reload($order)->revision_no);
        $this->assertSame('0.00', $this->balanceOf($order), 'Revizyon sürerken eski borç kalır.');

        // Değişiklik yoksa cari hareketi yazılmaz.
        $count = $this->db(fn () => AccountTransaction::query()->count());
        $this->finishRevision($order)->assertSessionHasNoErrors();
        $this->assertSame($count, $this->db(fn () => AccountTransaction::query()->count()));

        // Danışman revizyondaki servise dokunamaz; yönetici parça ekler, parça tamamlanınca stoktan düşer.
        $this->revise($order);
        $this->loginAs('danisman', ['servis_danismani']);
        $this->addLine($order, ['description' => 'x'])->assertSessionHasErrors('line');
        $this->loginAs('yonetici', ['isletme_yoneticisi']);
        $this->addLine($order, ['line_type' => 'part', 'product_code' => 'FLT', 'quantity' => '2'])->assertSessionHasNoErrors();
        $this->finishRevision($order)->assertSessionHasNoErrors();
        $order = $this->reload($order);
        $this->assertSame([ServiceStatus::Delivered, true, '1200.00'], [$order->status, $order->is_locked, $order->grand_total]);
        $this->assertSame('200.00', $this->balanceOf($order));
        $this->assertSame('98.000', $this->db(fn () => (string) ProductStock::query()->where('product_id', $product->id)->sum('quantity')));
        $this->assertSame($count + 2, $this->db(fn () => AccountTransaction::query()->count()), 'Ters kayıt ve yeni borç.');
        $this->addLine($order, ['description' => 'x'])->assertSessionHasErrors('line');
        $this->assertBooksBalance();
    }

    public function test_services_waiting_ready_from_before_pricing_must_be_priced_and_closed_first(): void
    {
        $order = $this->newService();
        $this->addLine($order, ['description' => 'Eski iş'])->assertSessionHasNoErrors();
        $this->db(function () use ($order): void {
            DB::connection('tenant')->table('service_order_items')->where('service_order_id', $order->id)->update(['status' => 'approved']);
            ServiceOrder::query()->whereKey($order->id)->update(['status' => 'ready', 'completed_at' => now()]);
        });

        $this->deliver($order)->assertSessionHasErrors('service');
        $this->open("servisler/{$order->uuid}")->assertOk()->assertSee('Servisi kapat');
        $this->priceLine($order, $this->reload($order)->items->sole(), ['unit_price' => '400'])->assertSessionHasNoErrors();
        $this->send("servisler/{$order->uuid}/kapat", ['lock_version' => $this->reload($order)->lock_version])->assertSessionHasNoErrors();
        $this->assertSame('400.00', $this->balanceOf($order));
        $this->send("servisler/{$order->uuid}/kapat", ['lock_version' => $this->reload($order)->lock_version])->assertSessionHasErrors('service');
        $this->deliver($order)->assertSessionHasNoErrors();
        $this->assertBooksBalance();
    }

    public function test_closing_requires_permission_and_closed_page_shows_totals_and_statement(): void
    {
        $order = $this->newService();
        $this->addLine($order, ['description' => 'Fren', 'unit_price' => '600'])->assertSessionHasNoErrors();
        $this->move($order, 'in_progress')->assertSessionHasNoErrors();
        $this->db(fn () => Role::query()->where('name', 'servis_danismani')->sole()->revokePermissionTo('servis.kapat'));
        $this->loginAs('danisman', ['servis_danismani']);
        $this->move($order, 'ready')->assertSessionHasErrors('service');
        $this->db(fn () => Role::query()->where('name', 'servis_danismani')->sole()->givePermissionTo('servis.kapat'));
        $this->move($order, 'ready', ['expected_total' => '600.00'])->assertSessionHasNoErrors();
        $this->open("servisler/{$order->uuid}")->assertOk()->assertSee('600,00 TL')->assertSee('Kalan');
        $this->open("servisler/{$order->uuid}/dokum")->assertOk()->assertSee('600,00')->assertSee('Mali belge değildir');
    }

    public function test_customer_with_a_balance_cannot_be_anonymized(): void
    {
        $order = $this->closedService('100');
        $customer = $this->db(fn () => Customer::query()->findOrFail($order->customer_id));
        $this->send("musteriler/{$customer->uuid}/anonimlestir", ['confirm_no' => $customer->customer_no])->assertSessionHasErrors();
        $this->assertSame('Ayşe Borçlu', $this->db(fn () => Customer::query()->findOrFail($customer->id)->display_name));
        $this->collect($this->accountOf($order), '100')->assertSessionHasNoErrors();
        $this->send("musteriler/{$customer->uuid}/anonimlestir", ['confirm_no' => $customer->customer_no])->assertSessionHasNoErrors();
        $this->assertBooksBalance();
    }

    private function revise(ServiceOrder $order): void
    {
        $this->send("servisler/{$order->uuid}/revizyon", ['reason' => 'Fatura düzeltmesi', 'lock_version' => $this->reload($order)->lock_version])->assertSessionHasNoErrors();
    }

    private function finishRevision(ServiceOrder $order): TestResponse
    {
        return $this->send("servisler/{$order->uuid}/revizyon/tamamla", ['lock_version' => $this->reload($order)->lock_version]);
    }
}
