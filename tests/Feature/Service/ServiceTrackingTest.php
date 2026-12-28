<?php

namespace Tests\Feature\Service;

use App\Modules\Core\Enums\SettingType;
use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Customer\Models\Customer;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Models\ServiceOrderItem;
use App\Modules\Service\Models\ServiceTrackingLink;
use App\Modules\Service\Support\ServiceReceipt;
use App\Modules\Vehicle\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\InteractsWithAccounting;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/**
 * Müşteri takip sayfası ve servis fişi (Aşama 9): bağlantının ömrü, müşterinin gördüğü ve görmediği bilgiler,
 * tutar durumları, PDF, hız sınırları ve panel yetkileri.
 */
class ServiceTrackingTest extends TestCase
{
    use InteractsWithAccounting;
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    private const INVALID = 'Bağlantı geçersiz veya süresi dolmuş';

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootAccounting('takipoto');
        $this->db(fn () => Branch::query()->where('is_default', true)->update(['phone' => '0212 555 44 33', 'address' => 'Sanayi Sok. 5', 'district' => 'Şişli', 'city' => 'İstanbul']));
    }

    public function test_intake_creates_an_encrypted_link_that_never_reaches_the_activity_log(): void
    {
        $order = $this->newService();
        $token = $this->token($order);

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{40}$/', $token);
        $row = $this->db(fn () => (array) DB::connection('tenant')->table('service_tracking_links')->sole());
        $this->assertStringNotContainsString($token, (string) $row['token']);
        $this->assertSame(hash('sha256', $token), $row['token_hash']);
        $this->assertSame([], array_intersect(['token', 'token_hash'], array_keys($this->db(fn () => ServiceTrackingLink::query()->sole()->toArray()))));

        $this->send("servisler/{$order->uuid}/takip/yenile")->assertSessionHasNoErrors();
        $this->send("servisler/{$order->uuid}/takip", [], 'delete')->assertSessionHasNoErrors();
        $log = $this->db(fn () => DB::connection('tenant')->table('activity_log')->get()->toJson());
        foreach (['service.tracking_created', 'service.tracking_renewed', 'service.tracking_revoked'] as $event) {
            $this->assertStringContainsString($event, $log);
        }
        $this->assertStringNotContainsString($token, $log);
        $this->assertStringNotContainsString($this->token($order), $log);
    }

    public function test_page_needs_no_session_and_sends_protective_headers(): void
    {
        $order = $this->newService();
        $this->send('cikis');

        $response = $this->track($order)->assertOk()->assertSee('Aracınız kabul edildi')->assertSee($order->tracking_no)->assertSee('34 CAR 01')->assertSee('tel:02125554433', false);
        $this->assertSame([], $response->headers->getCookies());
        $this->assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
        $this->assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString("default-src 'none'", (string) $response->headers->get('Content-Security-Policy'));
        $response->assertDontSee('<script', false)->assertDontSee('style=', false);
    }

    public function test_wrong_renewed_revoked_and_expired_codes_get_the_same_response(): void
    {
        $order = $this->newService();
        $first = $this->token($order);
        $expected = $this->trackToken(str_repeat('A', 40))->assertNotFound()->assertSee(self::INVALID)->getContent();
        $this->assertSame($expected, $this->trackToken('kisa')->assertNotFound()->getContent());

        $this->send("servisler/{$order->uuid}/takip/yenile")->assertSessionHasNoErrors();
        $second = $this->token($order);
        $this->assertNotSame($first, $second);
        $this->assertSame($expected, $this->trackToken($first)->assertNotFound()->getContent());
        $this->trackToken($second)->assertOk();

        $this->send("servisler/{$order->uuid}/takip", [], 'delete')->assertSessionHasNoErrors();
        $this->assertSame($expected, $this->trackToken($second)->assertNotFound()->getContent());

        // "Oluştur" kapatılmış bağlantıyı açmaz; yeniden açmak hep yeni kod üretir.
        $this->send("servisler/{$order->uuid}/takip")->assertSessionHasNoErrors();
        $this->trackToken($second)->assertNotFound();
        $this->send("servisler/{$order->uuid}/takip/yenile")->assertSessionHasNoErrors();
        $third = $this->token($order);
        $this->trackToken($third)->assertOk();
        $this->trackToken($second)->assertNotFound();

        $this->move($order, 'cancelled', ['reason' => 'Vazgeçildi'])->assertSessionHasNoErrors();
        $this->travel(31)->days();
        Cache::flush();
        $this->assertSame($expected, $this->trackToken($third)->assertNotFound()->getContent());
    }

    #[DataProvider('closingStatuses')]
    public function test_link_closes_exactly_thirty_days_after_delivery_or_cancellation(string $status): void
    {
        $this->freezeSecond();
        $order = $status === 'delivered' ? $this->closedService() : $this->newService();
        $this->travel(90)->days();
        $this->loginOwner();
        $this->track($order)->assertOk();

        ($status === 'delivered' ? $this->deliver($order, ['balance_reason' => 'Veresiye']) : $this->move($order, 'cancelled', ['reason' => 'Vazgeçildi']))->assertSessionHasNoErrors();
        $closedAt = now()->toImmutable();
        $this->assertSame($status, $this->reload($order)->status->value);

        $this->travelTo($closedAt->addDays(30)->subSecond());
        $this->track($order)->assertOk();
        $this->travelTo($closedAt->addDays(30));
        $this->track($order)->assertNotFound()->assertSee(self::INVALID);

        // Süresi dolan bağlantı yenilenerek de açılamaz.
        $this->loginOwner();
        $this->send("servisler/{$order->uuid}/takip/yenile")->assertSessionHasErrors('service');
    }

    /** @return array<string, array{string}> */
    public static function closingStatuses(): array
    {
        return ['teslim' => ['delivered'], 'iptal' => ['cancelled']];
    }

    public function test_private_details_never_reach_the_customer_page_or_its_receipt(): void
    {
        $order = $this->closedService();
        $this->db(function () use ($order): void {
            ServiceOrder::query()->whereKey($order->id)->update(['complaint' => 'GIZLI-SIKAYET', 'diagnosis' => 'GIZLI-TESPIT', 'internal_note' => 'GIZLI-NOT']);
            Vehicle::query()->whereKey($order->vehicle_id)->update(['vin' => 'GIZLISASI12345678']);
        });
        $customerNo = $this->db(fn () => Customer::query()->findOrFail($order->customer_id)->customer_no);
        $receipt = $this->db(fn () => app(ServiceReceipt::class)->html($this->fresh($order), 'Takip Oto', false));

        foreach ([$this->track($order)->assertOk()->getContent(), $receipt] as $html) {
            foreach (['Borçlu', '123 45 67', '5321234567', $customerNo, 'GIZLI-SIKAYET', 'GIZLI-TESPIT', 'GIZLI-NOT', 'GIZLISASI'] as $secret) {
                $this->assertStringNotContainsString($secret, (string) $html);
            }
        }

        $panel = $this->db(fn () => app(ServiceReceipt::class)->html($this->fresh($order), 'Takip Oto', true));
        $this->assertStringContainsString('Ayşe Borçlu ('.$customerNo.')', $panel);
    }

    public function test_cancelled_service_hides_the_reason_steps_and_lines(): void
    {
        $order = $this->newService();
        $this->addLine($order, ['description' => 'Fren balatası', 'unit_price' => '500']);
        $this->move($order, 'in_progress')->assertSessionHasNoErrors();
        $this->move($order, 'cancelled', ['reason' => 'GIZLI-GEREKCE'])->assertSessionHasNoErrors();

        $this->track($order)->assertOk()->assertSee('Servis kaydı iptal edildi')->assertSee('Bilgi için servisi arayın.')
            ->assertDontSee('GIZLI-GEREKCE')->assertDontSee('Fren balatası')->assertDontSee('osp-steps')->assertDontSee('Toplam');
    }

    public function test_amounts_before_and_after_closing(): void
    {
        $order = $this->newService();
        $this->addLine($order, ['description' => 'Fren balatası', 'unit_price' => '1500'])->assertSessionHasNoErrors();
        $this->track($order)->assertDontSee('Fren balatası')->assertDontSee('1.500,00');

        $this->move($order, 'in_progress')->assertSessionHasNoErrors();
        $this->track($order)->assertSee('Onaylanan işler')->assertSee('Fren balatası')->assertSee('1.500,00')->assertSee('Kesin tutar kapanışta belli olur.')->assertDontSee('Servis fişini indir');

        $this->addLine($order, ['description' => 'Yeni taslak iş', 'unit_price' => '900'])->assertSessionHasNoErrors();
        $this->track($order)->assertDontSee('Yeni taslak iş')->assertSee('1.500,00');
        $draft = $this->reload($order)->items->last();
        $this->send("servisler/{$order->uuid}/satirlar/{$draft->id}", [], 'delete')->assertSessionHasNoErrors();

        // Onaylı satırın fiyatı yoksa yarım toplam gösterilmez.
        $line = $this->reload($order)->items->first();
        $this->priceLine($order, $line, ['unit_price' => '0'])->assertSessionHasNoErrors();
        $this->track($order)->assertSee('Tutar hazırlanıyor')->assertDontSee('1.500,00');

        $this->priceLine($order, $line, ['unit_price' => '1500', 'discount_type' => 'amount', 'discount_value' => '100'])->assertSessionHasNoErrors();
        $this->move($order, 'ready')->assertSessionHasNoErrors();
        $this->collect($this->accountOf($order), '400', ['service_order_id' => $order->id])->assertSessionHasNoErrors();
        $this->track($order)->assertSee('Aracınız teslime hazır')->assertSee('Yapılan işler')->assertSee('İndirim')->assertSee('1.400,00')
            ->assertSee('Bu servise alınan ödeme')->assertSee('400,00')->assertSee('Servis fişini indir')
            ->assertDontSee('Kesin tutar kapanışta')->assertDontSee('Kalan')->assertDontSee('1.000,00');
    }

    public function test_revision_hides_the_amount_and_the_receipt_until_it_is_completed(): void
    {
        $order = $this->closedService();
        $this->deliver($order, ['balance_reason' => 'Veresiye'])->assertSessionHasNoErrors();
        $this->track($order)->assertSee('Aracınız teslim edildi')->assertSee('1.000,00');
        $this->track($order, '/fis')->assertOk();

        $this->send("servisler/{$order->uuid}/revizyon", ['reason' => 'Tutar düzeltme', 'lock_version' => $this->reload($order)->lock_version])->assertSessionHasNoErrors();
        $this->track($order)->assertSee('Tutar güncelleniyor')->assertDontSee('1.000,00')->assertDontSee('Servis fişini indir');
        $this->track($order, '/fis')->assertNotFound();
        $this->open("servisler/{$order->uuid}/fis")->assertRedirect()->assertSessionHas('warning');

        $this->send("servisler/{$order->uuid}/revizyon/tamamla", ['lock_version' => $this->reload($order)->lock_version])->assertSessionHasNoErrors();
        $this->track($order)->assertSee('1.000,00');
        $this->track($order, '/fis')->assertOk();
    }

    public function test_pending_approval_shows_the_job_and_its_amount(): void
    {
        $order = $this->newService();
        $this->addLine($order, ['description' => 'Amortisör', 'unit_price' => '2500'])->assertSessionHasNoErrors();
        $this->send("servisler/{$order->uuid}/onay", ['description' => 'Ön amortisörler değişmeli', 'channel' => 'phone', 'lock_version' => $this->reload($order)->lock_version])->assertSessionHasNoErrors();

        $this->track($order)->assertSee('Onayınız bekleniyor')->assertSee('Ön amortisörler değişmeli')->assertSee('2.500,00')->assertSee('servisi arayın');
        $this->setting(TenantSettings::TRACKING_SHOWS_AMOUNTS, false);
        $this->track($order)->assertSee('Ön amortisörler değişmeli')->assertDontSee('2.500,00');
    }

    public function test_promised_time_and_missing_branch_phone(): void
    {
        $order = $this->newService();
        $this->db(fn () => ServiceOrder::query()->whereKey($order->id)->update(['promised_at' => now()->addHours(5)]));
        $this->track($order)->assertSee('Tahmini teslim: '.now()->addHours(5)->timezone('Europe/Istanbul')->format('d.m.Y H:i'));

        $this->db(fn () => ServiceOrder::query()->whereKey($order->id)->update(['promised_at' => now()->subHour()]));
        $this->track($order)->assertSee('Teslim zamanı güncelleniyor, servisi arayabilirsiniz.')->assertDontSee('Tahmini teslim');

        $this->open('yonetim/ayarlar')->assertDontSee('Telefonu girilmemiş şube');
        $this->db(fn () => Branch::query()->update(['phone' => null]));
        $this->track($order)->assertOk()->assertDontSee('Servisi ara</a>', false);
        $this->open('yonetim/ayarlar')->assertSee('Telefonu girilmemiş şube');
    }

    public function test_receipt_is_a_pdf_only_for_a_closed_service(): void
    {
        $open = $this->newService('34 ACK 01');
        $this->track($open, '/fis')->assertNotFound()->assertSee(self::INVALID);
        $this->open("servisler/{$open->uuid}/fis")->assertRedirect()->assertSessionHas('warning');
        $this->assertThrows(fn () => $this->db(fn () => app(ServiceReceipt::class)->html($this->fresh($open), 'X', true)), LogicException::class);

        $order = $this->closedService('1234,50', '34 KPL 01');
        $this->db(fn () => ServiceOrderItem::query()->where('service_order_id', $order->id)->update(['description' => 'Şanzıman yağı değişimi ğüşıöç İĞÜŞÖÇ']));

        foreach ([$this->track($order, '/fis'), $this->open("servisler/{$order->uuid}/fis")] as $response) {
            $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
            $this->assertStringContainsString("servis-fisi-{$order->tracking_no}.pdf", (string) $response->headers->get('Content-Disposition'));
        }

        $html = $this->db(fn () => app(ServiceReceipt::class)->html($this->fresh($order), 'Takip Oto', true));
        foreach (['Şanzıman yağı değişimi ğüşıöç İĞÜŞÖÇ', '1.234,50', 'Mali belge değildir', 'Genel toplam'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }

    public function test_settings_close_the_page_or_hide_the_amounts(): void
    {
        $order = $this->closedService();
        $form = ['takip_acik' => '1', 'servis_indirim_siniri' => '10'];
        $this->open('yonetim/ayarlar')->assertOk()->assertSee('Müşteri takip sayfası');

        $this->send('yonetim/ayarlar', $form, 'put')->assertSessionHasNoErrors();
        $this->track($order)->assertOk()->assertSee('Yapılan işler')->assertDontSee('1.000,00')->assertDontSee('Servis fişini indir');
        $this->track($order, '/fis')->assertNotFound();
        $this->open("servisler/{$order->uuid}/fis")->assertOk();

        $this->send('yonetim/ayarlar', ['takip_acik' => '0'] + $form, 'put')->assertSessionHasNoErrors();
        $this->track($order)->assertOk()->assertSee('Bilgi için servisi arayın')->assertDontSee('34 CAR 01')->assertDontSee($order->tracking_no);
        $this->open("servisler/{$order->uuid}")->assertSee('Takip sayfası ayarlardan kapalı');
    }

    #[DataProvider('restrictedStatuses')]
    public function test_restricted_tenant_shows_only_the_branch_contact(TenantStatus $status): void
    {
        $order = $this->closedService();
        $this->tenant->forceFill(['status' => $status])->save();

        $this->track($order)->assertOk()->assertSee('Bilgi için servisi arayın')->assertSee('0212 555 44 33')
            ->assertDontSee('34 CAR 01')->assertDontSee('1.000,00')->assertDontSee('askı')->assertDontSee('abonelik');
        $this->track($order, '/fis')->assertNotFound();
        $this->trackToken(str_repeat('B', 40))->assertNotFound()->assertSee(self::INVALID);
    }

    /** @return array<string, array{TenantStatus}> */
    public static function restrictedStatuses(): array
    {
        return ['askıda' => [TenantStatus::Suspended], 'iptal' => [TenantStatus::Cancelled]];
    }

    public function test_anonymizing_the_customer_closes_all_links(): void
    {
        $first = $this->newService();
        $customer = $this->db(fn () => Customer::query()->findOrFail($first->customer_id));
        $second = $this->serviceFor($customer, '34 CAR 02');
        foreach ([$first, $second] as $order) {
            $this->move($order, 'cancelled', ['reason' => 'Vazgeçildi'])->assertSessionHasNoErrors();
        }

        $this->send("musteriler/{$customer->uuid}/anonimlestir", ['confirm_no' => $customer->customer_no])->assertSessionHasNoErrors();
        $this->track($first)->assertNotFound();
        $this->track($second)->assertNotFound();
        $this->send("servisler/{$first->uuid}/takip/yenile")->assertSessionHasErrors('service');
        $this->track($first)->assertNotFound();
    }

    public function test_rate_limits(): void
    {
        $order = $this->closedService();

        foreach (range(1, 5) as $i) {
            $this->track($order, '/fis')->assertOk();
        }
        $this->track($order, '/fis')->assertStatus(429)->assertSee('Çok sık denendi')->assertHeader('Retry-After');

        Cache::flush();
        foreach (range(1, 10) as $i) {
            $this->trackToken(str_repeat((string) ($i % 10), 40))->assertNotFound();
        }
        $this->trackToken(str_repeat('Z', 40))->assertStatus(429)->assertHeader('Retry-After');
        // Aynı ağdaki gerçek müşteri geçersiz denemelerden etkilenmez.
        $this->track($order)->assertOk();

        Cache::flush();
        foreach (range(1, 60) as $i) {
            $this->track($order)->assertOk();
        }
        $this->track($order)->assertStatus(429)->assertSee('Çok sık denendi');
    }

    public function test_panel_box_shows_the_link_whatsapp_message_and_card(): void
    {
        $order = $this->newService();
        $url = $this->panelUrl($this->tenant, 'takip/'.$this->token($order));

        $this->open("servisler/{$order->uuid}")->assertOk()->assertSee('Müşteri takibi')->assertSee($url)->assertDontSee('wa.me');
        $this->db(fn () => Customer::query()->whereKey($order->customer_id)->update(['notification_consent' => true]));
        $this->open("servisler/{$order->uuid}")->assertSee('https://wa.me/905321234567?text=', false)->assertSee(rawurlencode($url), false);
        $this->open("servisler/{$order->uuid}/takip/kart")->assertOk()->assertSee('data:image/svg+xml;base64,', false)->assertSee($order->tracking_no)->assertDontSee('Borçlu');

        // İş emri atölyeye gider: bağlantı taşımaz.
        $this->open("servisler/{$order->uuid}/yazdir")->assertOk()->assertDontSee('/takip/');

        // Aşama 9'dan önce açılmış serviste bağlantı elle oluşturulur.
        $this->db(fn () => ServiceTrackingLink::query()->delete());
        $this->open("servisler/{$order->uuid}")->assertSee('Bağlantı oluştur');
        $this->open("servisler/{$order->uuid}/takip/kart")->assertRedirect()->assertSessionHas('warning');
        $this->send("servisler/{$order->uuid}/takip")->assertSessionHasNoErrors();
        $this->track($order)->assertOk();
        $this->assertSame(2, $this->db(fn () => ActivityLog::query()->where('event', 'service.tracking_created')->count()));
    }

    public function test_technician_and_accountant_cannot_see_or_manage_the_link(): void
    {
        $order = $this->closedService();
        $token = $this->token($order);

        $this->setting(TenantSettings::TECHNICIAN_LOGIN, true);
        $technician = $this->loginAs('usta', ['teknisyen']);
        $this->db(fn () => ServiceOrderItem::query()->where('service_order_id', $order->id)->update(['technician_id' => $technician->id]));
        $this->open("servisler/{$order->uuid}")->assertOk()->assertDontSee($token)->assertDontSee('Müşteri takibi');
        $this->open("servisler/{$order->uuid}/fis")->assertForbidden();
        $this->assertLinkIsProtected($order, $token);

        $this->loginAs('mali', ['muhasebe']);
        $this->open("servisler/{$order->uuid}")->assertOk()->assertDontSee($token);
        $this->open("servisler/{$order->uuid}/fis")->assertOk();
        $this->assertLinkIsProtected($order, $token);

        $this->loginAs('danisman', ['servis_danismani']);
        $this->open("servisler/{$order->uuid}")->assertOk()->assertSee($token);
        $this->send("servisler/{$order->uuid}/takip/yenile")->assertSessionHasNoErrors();
        $this->assertNotSame($token, $this->token($order));
    }

    private function assertLinkIsProtected(ServiceOrder $order, string $token): void
    {
        $this->open("servisler/{$order->uuid}/takip/kart")->assertForbidden();
        $this->send("servisler/{$order->uuid}/takip")->assertForbidden();
        $this->send("servisler/{$order->uuid}/takip/yenile")->assertForbidden();
        $this->send("servisler/{$order->uuid}/takip", [], 'delete')->assertForbidden();
        $this->assertSame($token, $this->token($order));
    }

    private function fresh(ServiceOrder $order): ServiceOrder
    {
        return ServiceOrder::query()->findOrFail($order->id);
    }

    private function token(ServiceOrder $order): string
    {
        return $this->db(fn () => ServiceTrackingLink::query()->where('service_order_id', $order->id)->sole()->token);
    }

    private function track(ServiceOrder $order, string $suffix = ''): TestResponse
    {
        return $this->trackToken($this->token($order).$suffix);
    }

    private function trackToken(string $token): TestResponse
    {
        return $this->open('takip/'.$token);
    }

    private function setting(string $key, bool $value): void
    {
        $owner = $this->ownerEmployee();
        $this->db(fn () => app(TenantSettings::class)->set($key, $value, SettingType::Boolean, $owner->id));
    }
}
