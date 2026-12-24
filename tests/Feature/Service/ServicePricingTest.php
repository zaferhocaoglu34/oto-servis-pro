<?php

namespace Tests\Feature\Service;

use App\Modules\Core\Enums\SettingType;
use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Service\Models\LaborDefinition;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Models\ServiceOrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithAccounting;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/** Servis satırı fiyatı, KDV, satır ve genel indirim, indirim sınırı ve onay tutarı (Aşama 8). */
class ServicePricingTest extends TestCase
{
    use InteractsWithAccounting;
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAccounting('fiyatoto');
    }

    public function test_lines_take_card_prices_and_order_totals_follow_every_change(): void
    {
        $labor = $this->labor('BKM', ['unit_price' => '1200', 'price_includes_vat' => true, 'vat_rate' => '20']);
        $this->product('YAG', ['sale_price' => '320', 'vat_rate' => '20']);
        $order = $this->newService();

        $this->addLine($order, ['labor_definition_id' => $labor])->assertSessionHasNoErrors();
        $this->addLine($order, ['line_type' => 'part', 'product_code' => 'YAG', 'quantity' => '4'])->assertSessionHasNoErrors();
        [$work, $oil] = $this->reload($order)->items->all();
        $this->assertSame(['1200.00', '20.00', true], [$work->unit_price, $work->vat_rate, $work->price_includes_vat]);
        $this->assertSame(['320.00', false], [$oil->unit_price, $oil->price_includes_vat]);

        // Satır indirimi %10; brüt 1.200 + 1.536 = 2.736, indirim 120, ödenecek 2.616, KDV 180 + 256.
        $this->priceLine($order, $work, ['discount_type' => 'rate', 'discount_value' => '10'])->assertSessionHasNoErrors();
        $this->assertTotals($order, '2736.00', '120.00', '436.00', '2616.00');

        // Genel indirim 100 TL satırlara oranlı dağılır: 1080/2616 ve 1536/2616.
        $this->send("servisler/{$order->uuid}/indirim", ['general_discount_type' => 'amount', 'general_discount' => '100'])->assertSessionHasNoErrors();
        [$work, $oil] = $this->reload($order)->items->all();
        $this->assertSame(['161.28', '58.72'], [$work->discount_amount, $oil->discount_amount]);
        $this->assertSame('2516.00', $this->reload($order)->grand_total);

        $this->send("servisler/{$order->uuid}/indirim", ['clear' => '1'])->assertSessionHasNoErrors();
        $this->assertTotals($order, '2736.00', '0.00', '456.00', '2736.00');

        $this->send("servisler/{$order->uuid}/satirlar/{$oil->id}", [], 'delete')->assertSessionHasNoErrors();
        $this->assertTotals($order, '1200.00', '0.00', '200.00', '1200.00');
        $this->open("servisler/{$order->uuid}")->assertOk()->assertSee('1.200,00');
        $this->assertBooksBalance();
    }

    public function test_approved_line_keeps_quantity_but_price_can_change_until_closing_and_is_logged(): void
    {
        $order = $this->newService();
        $this->addLine($order, ['description' => 'Balata', 'unit_price' => '500'])->assertSessionHasNoErrors();
        $this->move($order, 'in_progress')->assertSessionHasNoErrors();
        $line = $this->reload($order)->items->sole();

        $this->send("servisler/{$order->uuid}/satirlar/{$line->id}", ['description' => 'Balata', 'quantity' => '2'], 'put')->assertSessionHasErrors('line');
        $this->priceLine($order, $line, ['unit_price' => '650,50'])->assertSessionHasNoErrors();
        $this->assertSame('650.50', $this->reload($order)->grand_total);
        $log = $this->db(fn () => ActivityLog::query()->where('event', 'service.line_priced')->sole());
        $this->assertSame(['500.00', '650.50'], [$log->old_values['unit_price'], $log->new_values['unit_price']]);

        $this->priceLine($order, $line, ['unit_price' => '-1'])->assertSessionHasErrors('unit_price');
        $this->priceLine($order, $line, ['vat_rate' => '101'])->assertSessionHasErrors('vat_rate');
        $this->priceLine($order, $line, ['discount_type' => 'rate', 'discount_value' => '101'])->assertSessionHasErrors('discount_value');
        $this->priceLine($order, $line, ['discount_type' => 'amount', 'discount_value' => '650,51'])->assertSessionHasErrors('discount_value');

        $this->move($order, 'ready')->assertSessionHasNoErrors();
        $this->priceLine($order, $line, ['unit_price' => '1'])->assertSessionHasErrors('line');
        $this->addLine($order, ['description' => 'Geç'])->assertSessionHasErrors('line');
        $this->send("servisler/{$order->uuid}/satirlar/{$line->id}/iptal")->assertSessionHasErrors('line');
        $this->send("servisler/{$order->uuid}/indirim", ['general_discount_type' => 'rate', 'general_discount' => '1'])->assertSessionHasErrors('line');
        $this->assertBooksBalance();
    }

    public function test_advisor_discount_limit_counts_line_general_and_below_card_price(): void
    {
        $labor = $this->labor('MTR', ['unit_price' => '1000', 'price_includes_vat' => true]);
        $order = $this->newService();
        $this->addLine($order, ['labor_definition_id' => $labor])->assertSessionHasNoErrors();
        $this->addLine($order, ['description' => 'Kartsız iş', 'unit_price' => '1000'])->assertSessionHasNoErrors();
        [$card, $free] = $this->reload($order)->items->all();

        $this->loginAs('danisman', ['servis_danismani']);
        // Sınır %10: 2.000 TL toplamda en çok 200 TL.
        $this->priceLine($order, $card, ['discount_type' => 'amount', 'discount_value' => '200'])->assertSessionHasNoErrors();
        $this->priceLine($order, $card, ['discount_type' => 'amount', 'discount_value' => '200,01'])->assertSessionHasErrors('discount_value');
        $this->priceLine($order, $card, ['unit_price' => '900', 'discount_type' => 'amount', 'discount_value' => '101'])->assertSessionHasErrors('discount_value');
        $this->send("servisler/{$order->uuid}/indirim", ['general_discount_type' => 'amount', 'general_discount' => '1'])->assertSessionHasErrors('general_discount');
        // Kartsız satırda fiyat karşılaştırması yoktur ama toplam küçüldüğü için sınır aşılır.
        $this->priceLine($order, $free, ['unit_price' => '10'])->assertSessionHasErrors('discount_value');
        // İndirimsiz satırı silerek de sınır aşılamaz.
        $this->send("servisler/{$order->uuid}/satirlar/{$free->id}", [], 'delete')->assertSessionHasErrors('line');
        $this->assertSame('1800.00', $this->reload($order)->grand_total);
        // Fiyat kart fiyatının üstüne çıkabilir, indirim azaltılabilir.
        $this->priceLine($order, $card, ['unit_price' => '1100', 'discount_type' => 'amount', 'discount_value' => '0'])->assertSessionHasNoErrors();

        // Sınır ayardan okunur; ayar.yonet yetkisi sınıra bağlı değildir.
        $this->db(fn () => app(TenantSettings::class)->set(TenantSettings::DISCOUNT_LIMIT, '25', SettingType::Decimal, null));
        $this->priceLine($order, $card, ['discount_type' => 'rate', 'discount_value' => '40'])->assertSessionHasNoErrors();
        $this->post($this->panelUrl($this->tenant, 'cikis'));
        $this->loginOwner();
        $this->priceLine($order, $card, ['discount_type' => 'rate', 'discount_value' => '90'])->assertSessionHasNoErrors();
        $this->assertBooksBalance();
    }

    public function test_technician_never_sees_or_sets_prices(): void
    {
        $labor = $this->labor('TKN', ['unit_price' => '777.77', 'price_includes_vat' => true]);
        $this->product('GZL', ['sale_price' => '888.88']);
        $order = $this->newService();
        $this->db(fn () => app(TenantSettings::class)->set(TenantSettings::TECHNICIAN_LOGIN, true, SettingType::Boolean, null));
        $technician = $this->loginAs('usta', ['teknisyen']);
        $this->db(fn () => ServiceOrderItem::query()->create(['service_order_id' => $order->id, 'line_type' => 'labor', 'description' => 'Atanan', 'quantity' => '1', 'unit_price' => '0', 'vat_rate' => '20', 'price_includes_vat' => true, 'line_subtotal' => '0', 'line_vat' => '0', 'line_total' => '0', 'technician_id' => $technician->id, 'status' => 'draft']));

        $this->addLine($order, ['labor_definition_id' => $labor, 'unit_price' => '5'])->assertSessionHasNoErrors();
        $line = $this->db(fn () => ServiceOrderItem::query()->where('labor_definition_id', $labor)->sole());
        $this->assertSame('777.77', $line->unit_price, 'Teknisyenin gönderdiği fiyat yok sayılır, kart fiyatı yazılır.');

        $this->open("servisler/{$order->uuid}")->assertOk()->assertDontSee('777,77')->assertDontSee('Genel toplam')->assertDontSee('Tahsilat');
        $this->open("servisler/{$order->uuid}/urun-bul?q=GZL")->assertOk()->assertJsonMissingPath('items.0.price');
        $this->priceLine($order, $line, ['unit_price' => '1'])->assertForbidden();
        $this->send("servisler/{$order->uuid}/indirim", ['general_discount_type' => 'rate', 'general_discount' => '1'])->assertForbidden();
        $this->open("servisler/{$order->uuid}/dokum")->assertForbidden();
        $this->open('cari')->assertForbidden();
    }

    public function test_approval_stores_draft_amount_and_changed_amount_needs_confirmation(): void
    {
        $order = $this->newService();
        $this->addLine($order, ['description' => 'Debriyaj', 'unit_price' => '4000'])->assertSessionHasNoErrors();
        $this->send("servisler/{$order->uuid}/onay", ['description' => 'Debriyaj', 'channel' => 'phone', 'lock_version' => $this->reload($order)->lock_version])->assertSessionHasNoErrors();
        $approval = $this->db(fn () => $order->approvals()->sole());
        $this->assertSame('4000.00', $approval->amount);

        $this->priceLine($order, $this->reload($order)->items->sole(), ['unit_price' => '4500'])->assertSessionHasNoErrors();
        $this->send("servisler/{$order->uuid}/onay/{$approval->id}", ['decision' => 'approved'])->assertSessionHasErrors('confirm_amount');
        $this->assertSame(ServiceStatus::AwaitingApproval, $this->reload($order)->status);
        $this->open("servisler/{$order->uuid}")->assertOk()->assertSee('Yeni tutar müşteriyle teyit edildi');
        $this->send("servisler/{$order->uuid}/onay/{$approval->id}", ['decision' => 'approved', 'confirm_amount' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('4500.00', $this->db(fn () => $order->approvals()->sole()->amount));
        $this->assertSame(ServiceStatus::InProgress, $this->reload($order)->status);
        $this->assertBooksBalance();
    }

    public function test_labor_definition_price_and_vat_are_managed_on_the_catalog_screen(): void
    {
        $this->send('tanimlar/iscilik', ['code' => 'ROT', 'name' => 'Rot ayarı', 'unit_price' => '1.250,50', 'price_includes_vat' => '0', 'vat_rate' => '10'])->assertSessionHasNoErrors();
        $definition = $this->db(fn () => LaborDefinition::query()->sole());
        $this->assertSame(['1250.50', false, '10.00'], [$definition->unit_price, $definition->price_includes_vat, $definition->vat_rate]);

        $this->send("tanimlar/iscilik/{$definition->id}", ['name' => 'Rot ayarı', 'unit_price' => '1300', 'price_includes_vat' => '1', 'vat_rate' => '20'], 'put')->assertSessionHasNoErrors();
        $this->assertSame('1300.00', $this->db(fn () => LaborDefinition::query()->sole()->unit_price));
        $this->send("tanimlar/iscilik/{$definition->id}", ['name' => 'Rot ayarı', 'unit_price' => 'abc'], 'put')->assertSessionHasErrors('unit_price');
        $this->open('tanimlar/iscilik')->assertOk()->assertSee('1.300,00');
    }

    public function test_discount_limit_is_managed_on_the_settings_screen(): void
    {
        $this->send('yonetim/ayarlar', ['servis_indirim_siniri' => '101'], 'put')->assertSessionHasErrors('servis_indirim_siniri');
        $this->send('yonetim/ayarlar', ['servis_indirim_siniri' => 'abc'], 'put')->assertSessionHasErrors('servis_indirim_siniri');
        $this->send('yonetim/ayarlar', ['servis_indirim_siniri' => '12,5'], 'put')->assertSessionHasNoErrors();
        $this->assertSame('12.50', $this->db(fn () => app(TenantSettings::class)->get(TenantSettings::DISCOUNT_LIMIT)));
        $this->open('yonetim/ayarlar')->assertOk()->assertSee('value="12,5"', false);
    }

    private function assertTotals(ServiceOrder $order, string $subtotal, string $discount, string $vat, string $grand): void
    {
        $o = $this->reload($order);
        $this->assertSame([$subtotal, $discount, $vat, $grand], [$o->subtotal, $o->discount_total, $o->vat_total, $o->grand_total]);
    }
}
