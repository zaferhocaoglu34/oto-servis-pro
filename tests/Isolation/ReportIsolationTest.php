<?php

namespace Tests\Isolation;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithAccounting;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/** Raporlarda ve genel bakışta işletme izolasyonu (Aşama 10): A'nın hiçbir rakamı B'nin ekranında veya dosyasında görünmez. */
class ReportIsolationTest extends TestCase
{
    use InteractsWithAccounting;
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    public function test_reports_exports_and_dashboard_of_tenant_b_never_contain_data_of_tenant_a(): void
    {
        $this->bootAccounting('raporizoa');
        $this->product('GIZLI', ['opening_quantity' => '7', 'opening_cost' => '1234']);
        $order = $this->closedService('98765');
        $this->collect($this->accountOf($order), '4321')->assertSessionHasNoErrors();
        $this->open('')->assertOk()->assertSee('94.444,00');
        $this->open('raporlar/alacak')->assertOk()->assertSee('94.444,00');
        $this->open('raporlar/stok')->assertOk()->assertSee('GIZLI');
        $this->post($this->panelUrl($this->tenant, 'cikis'));

        $this->bootAccounting('raporizob');
        $this->newService('34 BBB 01');
        foreach (['', 'raporlar/servis', 'raporlar/ciro', 'raporlar/teknisyen', 'raporlar/kasa', 'raporlar/alacak', 'raporlar/tedarikci', 'raporlar/stok'] as $path) {
            $page = $this->open($path)->assertOk();
            foreach (['98.765', '82.304', '4.321', '94.444', 'GIZLI', '8.638', '34 CAR 01', $order->uuid] as $secret) {
                $page->assertDontSee($secret);
            }
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'izo');
        file_put_contents($path, $this->open('raporlar/alacak/indir/excel')->assertOk()->getContent());
        $zip = new \ZipArchive;
        $zip->open($path);
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $this->assertStringNotContainsString('94444', (string) $zip->getFromIndex($i));
            $this->assertStringNotContainsString('raporizoa', (string) $zip->getFromIndex($i));
        }
        $zip->close();
        unlink($path);
    }
}
