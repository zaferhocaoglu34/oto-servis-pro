<?php

namespace Tests\Feature\Reporting;

use App\Modules\Accounting\Models\Payment;
use App\Modules\Service\Models\ServiceOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\InteractsWithAccounting;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\Support\InteractsWithReports;
use Tests\TestCase;

/** Ciro, kâr, servis, teknisyen, kasa ve stok raporları elle hesaplanmış bir ayla ve defterlerle karşılaştırılır (Aşama 10). */
class RevenueReportTest extends TestCase
{
    use InteractsWithAccounting;
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use InteractsWithReports;
    use RefreshDatabase;

    public function test_a_hand_calculated_month_matches_reports_and_ledgers(): void
    {
        $this->travelTo(Carbon::parse('2027-02-10 10:00', 'Europe/Istanbul')->utc());
        $this->bootAccounting('rapormart');
        $this->product('FLT', ['sale_price' => '120', 'price_includes_vat' => '1', 'vat_rate' => '20']);
        $this->closedService('1200', '34 RAP 01');

        // 1 Mart 01:30 (UTC'de hâlâ şubat): martın cirosudur. İşçilik 600 + 2 parça 240, parça maliyeti 2 × 10.
        $this->at('2027-03-01 01:30');
        $b = $this->newService('34 RAP 02');
        $this->addLine($b, ['description' => 'Filtre değişimi', 'unit_price' => '600'])->assertSessionHasNoErrors();
        $this->addLine($b, ['line_type' => 'part', 'product_code' => 'FLT', 'quantity' => '2'])->assertSessionHasNoErrors();
        $this->move($b, 'in_progress')->assertSessionHasNoErrors();
        $this->move($b, 'ready')->assertSessionHasNoErrors();

        // Kapanıp geri alınan servis ciroya girmez, açık kalır.
        $this->at('2027-03-05 12:00');
        $c = $this->closedService('240', '34 RAP 03');
        $this->move($c, 'in_progress', ['note' => 'Geri alındı', 'reason' => 'Geri alındı'])->assertSessionHasNoErrors();

        // Dış hizmetin maliyeti bilinmez: kâra katılmaz. 360 dahil = 300 hariç.
        $d = $this->newService('34 RAP 04');
        $this->addLine($d, ['line_type' => 'external', 'description' => 'Torna', 'unit_price' => '360'])->assertSessionHasNoErrors();
        $this->move($d, 'in_progress')->assertSessionHasNoErrors();
        $this->move($d, 'ready')->assertSessionHasNoErrors();

        // Kapanıp iptal edilen servis.
        $e = $this->closedService('480', '34 RAP 05');
        $this->move($e, 'cancelled', ['cancel_reason' => 'Vazgeçti', 'reason' => 'Vazgeçti'])->assertSessionHasNoErrors();

        // Tahsilat 10 Mart'ta alındı, 12 Mart'ta iptal edildi; 200 TL kapora durur.
        $this->at('2027-03-10 15:00');
        $this->collect($this->accountOf($d), '100', ['service_order_id' => $d->id])->assertSessionHasNoErrors();
        $this->collect($this->accountOf($b), '200')->assertSessionHasNoErrors();
        $cancelled = $this->db(fn () => Payment::query()->where('service_order_id', $d->id)->sole());
        $this->at('2027-03-12 09:00');
        $this->send("cari/tahsilatlar/{$cancelled->uuid}/iptal", ['reason' => 'Yanlış'])->assertSessionHasNoErrors();

        // Teslimden sonra revizyon: +120 işçilik, 1 Mart'a yazılır.
        $this->at('2027-03-03 01:30');
        $this->deliver($b)->assertSessionHasNoErrors();
        $this->at('2027-04-20 12:00');
        $this->send("servisler/{$b->uuid}/revizyon", ['reason' => 'Ek iş', 'lock_version' => $this->reload($b)->lock_version])->assertSessionHasNoErrors();
        $this->assertStringContainsString('1 servisin revizyonu sürüyor', implode(' ', $this->report('ciro', '2027-03-01', '2027-03-31')->notes));
        $this->addLine($b, ['description' => 'Ek iş', 'unit_price' => '120'])->assertSessionHasNoErrors();
        $this->send("servisler/{$b->uuid}/revizyon/tamamla", ['lock_version' => $this->reload($b)->lock_version])->assertSessionHasNoErrors();

        // Mart: B 960 + D 360 = 1.320 dahil, 1.100 hariç. Bilinen satış 800, maliyet 20 → kâr 780; bilinmeyen 300.
        $march = $this->report('ciro', '2027-03-01', '2027-03-31');
        $this->assertSame(['1100.00', '780.00', '300.00', '2', '10.0'], [
            $this->card($march, 'Ciro (KDV hariç)'), $this->card($march, 'Brüt kâr'), $this->card($march, 'Maliyeti bilinmeyen satış'),
            $this->card($march, 'Kapanan servis'), $this->card($march, 'Önceki döneme göre'),
        ]);
        $this->assertSame('1320.00', $this->total($march, 'Güne göre')['gross']);
        $this->assertSame('800.00', $this->rows($march, 'Güne göre')['01.03.2027']['net'], 'Gece yarısından sonra kapanan servis Türkiye gününe yazılır.');
        $types = $this->rows($march, 'İşçilik, parça ve dış hizmet');
        $this->assertSame(['600.00', '200.00', '300.00', '180.00'], [$types['İşçilik']['net'], $types['Parça']['net'], $types['Dış hizmet']['net'], $types['Parça']['profit']]);
        $this->assertSame(['1100.00', '220.00', '1320.00'], array_values(array_intersect_key($this->rows($march, 'KDV oranına göre')['%20'], ['net' => 1, 'vat' => 1, 'gross' => 1])));
        $revised = $this->rows($march, 'Revize edilen servisler');
        $this->assertSame([$this->reload($b)->tracking_no, '2027-03-01', null], [array_key_first($revised), current($revised)['closed'], current($revised)['state']]);
        $this->assertSame('0.00', $this->card($this->report('ciro', '2027-04-01', '2027-04-30'), 'Ciro (KDV hariç)'), 'Revizyon ayına ciro yazılmaz.');

        // Ciro (KDV dahil) cari defterdeki geçerli servis borçlarına eşittir.
        $year = $this->report('ciro', '2027-01-01', '2027-12-31');
        $ledger = $this->db(fn () => DB::connection('tenant')->selectOne("SELECT SUM(debit - credit) AS total FROM account_transactions WHERE source_type = 'service_order'")->total);
        $this->assertSame(['2520.00', $ledger], [$this->total($year, 'Aya göre')['gross'], $this->total($year, 'Aya göre')['gross']]);
        $this->assertSame('1000.00', $this->rows($year, 'Aya göre')['02.2027']['net']);

        // Maliyet izni olmadan maliyet hiçbir hücrede taşınmaz.
        $plain = $this->report('ciro', '2027-03-01', '2027-03-31', cost: false);
        foreach ($plain->tables as $table) {
            foreach ([...$table->rows, $table->total ?? []] as $row) {
                $this->assertSame([], $table->title === 'KDV oranına göre' ? [] : array_intersect(['cost', 'profit', 'unknown'], array_keys($row)), $table->title);
            }
        }
        $this->assertNotContains('Brüt kâr', array_map(fn ($c) => $c->label, $plain->cards));

        // Teknisyen: işçilik toplamı cirodaki işçiliğe eşit; satırlar atanmamış.
        $technician = $this->report('teknisyen', '2027-03-01', '2027-03-31');
        $this->assertSame(['name' => 'Atanmamış', 'services' => '1', 'lines' => '2', 'net' => '600.00'], $this->rows($technician, 'Teknisyene göre')['Atanmamış']);

        // Servis: martta 4 açılan, 1 teslim, 1 iptal; kalış 2 gün.
        $service = $this->report('servis', '2027-03-01', '2027-03-31');
        $this->assertSame(['4', '1', '1', '2.0'], [$this->card($service, 'Açılan servis'), $this->card($service, 'Teslim edilen'), $this->card($service, 'İptal edilen'), $this->card($service, 'Ortalama kalış süresi')]);
        $this->assertSame('1', $this->rows($service, 'En çok yapılan işler')['Filtre değişimi']['total']);

        // Kasa: 10 Mart 300 giriş, 12 Mart 100 çıkış, kapanış 200.
        $this->assertSame('300.00', $this->total($this->report('kasa', '2027-03-10'), 'Günün hareketleri')['amount']);
        $cash = $this->report('kasa', '2027-03-12');
        $kasa = $this->rows($cash, 'Hesaplara göre')['Merkez kasa'];
        $this->assertSame(['300.00', '0.00', '100.00', '200.00'], [$kasa['opening'], $kasa['in'], $kasa['out'], $kasa['closing']]);
        $month = $this->report('kasa', '2027-03-01', '2027-03-31');
        $this->assertSame('200.00', $this->card($month, 'Tahsilat'));
        $this->assertSame(['300.00', '100.00', '200.00'], array_values(array_intersect_key($this->rows($month, 'Ödeme şekline göre')['Nakit'], ['collected' => 1, 'cancelled' => 1, 'net' => 1])));
        $this->assertSame($this->cashBalance($this->cashAccount()), $kasa['closing']);

        // Stok: 98 adet × 10; martta 2 kullanıldı; ürün 90 günden yeni olduğu için hareketsiz sayılmaz.
        $stock = $this->report('stok', '2027-03-01', '2027-03-31');
        $this->assertSame('980.00', $this->card($stock, 'Stok değeri'));
        $used = $this->rows($stock, 'Servislerde en çok kullanılan parçalar')['FLT'];
        $this->assertSame(['2.000', '1', '20.00'], [$used['quantity'], $used['services'], $used['value']]);
        $this->assertSame([], $this->rows($stock, '90 gündür servise çıkmamış ürünler'));
        $this->at('2027-07-01 12:00');
        $idle = $this->rows($this->report('stok', '2027-07-01'), '90 gündür servise çıkmamış ürünler')['FLT'];
        $this->assertSame(['98.000', '2027-03-01', '980.00'], [$idle['quantity'], $idle['last'], $idle['value']]);
        $this->assertStringNotContainsString('980', json_encode($this->report('stok', '2027-07-01', cost: false)) ?: '');
        $this->assertBooksBalance();
    }

    public function test_service_delivered_without_closing_is_counted_but_not_in_revenue(): void
    {
        $this->bootAccounting('raporeski');
        $order = $this->newService();
        $this->db(fn () => ServiceOrder::query()->whereKey($order->id)->update(['status' => 'delivered', 'delivered_at' => now()]));
        $today = now('Europe/Istanbul')->toDateString();

        $this->assertSame('1', $this->card($this->report('servis', $today), 'Teslim edilen'));
        $revenue = $this->report('ciro', $today);
        $this->assertSame('0', $this->card($revenue, 'Kapanan servis'));
        $this->assertStringContainsString('1 servis fiyatlandırılıp kapatılmadan', implode(' ', $revenue->notes));
    }
}
