<?php

namespace Tests\Feature\Reporting;

use App\Modules\Core\Enums\SettingType;
use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Customer\Models\Customer;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Reporting\Export\PdfExport;
use App\Modules\Reporting\Support\ReportCatalog;
use App\Modules\Reporting\Support\ReportFilters;
use App\Modules\Reporting\Support\ReportPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Support\InteractsWithAccounting;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\Support\InteractsWithReports;
use Tests\TestCase;

/** Rapor ekranları, yetkiler, şube sınırı, Excel/PDF indirme ve genel bakış kartları (Aşama 10). */
class ReportScreenTest extends TestCase
{
    use InteractsWithAccounting;
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use InteractsWithReports;
    use RefreshDatabase;

    private const ALL = ['servis', 'ciro', 'teknisyen', 'kasa', 'alacak', 'tedarikci', 'stok'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAccounting('raporekran');
        $this->db(fn () => app(TenantSettings::class)->set(TenantSettings::TECHNICIAN_LOGIN, true, SettingType::Boolean, null));
    }

    public function test_each_role_opens_only_its_reports_and_costs_stay_hidden(): void
    {
        $this->product('FLT', ['opening_quantity' => '7', 'opening_cost' => '111']);
        $this->closedService('1200');
        $roles = [
            'isletme_yoneticisi' => self::ALL,
            'servis_danismani' => ['servis'],
            'muhasebe' => ['ciro', 'kasa', 'alacak', 'tedarikci'],
            'depo' => ['stok'],
            'teknisyen' => [],
        ];

        foreach (self::ALL as $key) {
            $this->open("raporlar/{$key}")->assertOk();
        }
        $this->open('raporlar/yok')->assertNotFound();
        $this->open('raporlar/servis/indir/csv')->assertNotFound();
        $this->open('raporlar')->assertOk()->assertSee('Ciro ve kâr');

        foreach ($roles as $role => $allowed) {
            $this->loginAs(str_replace('_', '', $role), [$role]);
            $this->open('raporlar')->assertStatus($allowed === [] ? 403 : 200);
            foreach (self::ALL as $key) {
                $status = in_array($key, $allowed, true) ? 200 : 403;
                $this->assertSame($status, $this->open("raporlar/{$key}")->status(), "{$role}: {$key}");
                if ($status === 403) {
                    $this->open("raporlar/{$key}/indir/excel")->assertForbidden();
                }
            }
        }

        // Servis raporu tutar göstermez; maliyet izni alınınca kâr ve stok değeri ekrandan kalkar.
        $this->loginAs('servisdanismani', ['servis_danismani']);
        $this->open('raporlar/servis')->assertOk()->assertDontSee(' TL')->assertDontSee('Ciro ve kâr');
        $this->loginAs('muhasebe', ['muhasebe']);
        $this->open('raporlar/ciro')->assertSee('Brüt kâr');
        $this->loginAs('depo', ['depo']);
        $this->open('raporlar/stok')->assertSee('777,00 TL');
        $this->db(function (): void {
            foreach (['muhasebe', 'depo'] as $name) {
                Role::query()->where('name', $name)->sole()->revokePermissionTo('maliyet.goruntule');
            }
        });
        $this->open('raporlar/stok')->assertOk()->assertSee('FLT')->assertDontSee('777')->assertDontSee('111')->assertDontSee('Ortalama maliyet');
        $this->loginAs('muhasebe', ['muhasebe']);
        $this->open('raporlar/ciro')->assertOk()->assertDontSee('kâr</div>', false)->assertDontSee('Parça maliyeti');
        $this->open('raporlar/tedarikci')->assertForbidden();
    }

    public function test_staff_sees_only_own_branch_and_owner_can_choose(): void
    {
        $order = $this->closedService('1200');
        $other = $this->db(fn () => Branch::query()->create(['code' => 'SB2', 'name' => 'İkinci Şube', 'is_active' => true]));
        $this->db(fn () => DB::connection('tenant')->table('service_orders')->where('id', $order->id)->update(['branch_id' => $other->id]));
        $main = $this->db(fn () => Branch::query()->where('is_default', true)->value('id'));

        $this->open('raporlar/ciro')->assertOk()->assertSee('1.000,00 TL')->assertSee('Şubeye göre');
        $this->open("raporlar/ciro?sube={$other->id}")->assertOk()->assertSee('1.000,00 TL');
        $this->open("raporlar/ciro?sube={$main}")->assertOk()->assertDontSee('1.000,00 TL');
        foreach (['999', 'abc'] as $bad) {
            $this->open("raporlar/ciro?sube={$bad}")->assertForbidden();
        }

        $this->loginAs('muhasebeci', ['muhasebe']);
        $this->open('raporlar/ciro')->assertOk()->assertDontSee('1.000,00 TL')->assertDontSee('İkinci Şube');
        $this->open("raporlar/ciro?sube={$other->id}")->assertForbidden();
        $this->open("raporlar/ciro/indir/excel?sube={$other->id}")->assertForbidden();
        $this->open('raporlar/alacak')->assertOk()->assertSee('1.200,00 TL');
    }

    public function test_bad_periods_are_explained_and_phone_needs_customer_permission(): void
    {
        $this->closedService('1200');
        foreach (['bas=2027-02-30&bit=2027-03-01', 'bas=2026-01-01&bit=2027-06-01', 'bas=2027-03-02&bit=2027-03-01', 'bas=2027-03-02', 'bas[]=1&bit=2027-03-01'] as $query) {
            $this->open("raporlar/kasa?{$query}")->assertRedirect($this->panelUrl($this->tenant, 'raporlar/kasa'))->assertSessionHasErrors('form');
        }
        $this->open('raporlar/alacak')->assertOk()->assertSee('0532 123 45 67');
        $this->loginAs('muhasebe', ['muhasebe']);
        $this->db(fn () => Role::query()->where('name', 'muhasebe')->sole()->revokePermissionTo('musteri.goruntule'));
        $this->open('raporlar/alacak')->assertOk()->assertSee('Ayşe Borçlu')->assertDontSee('0532 123 45 67')->assertDontSee('Telefon');
    }

    public function test_excel_and_pdf_carry_the_same_totals_and_are_logged(): void
    {
        $order = $this->closedService('1234.56');
        $name = '=HYPERLINK("http://kotu.example";"Şükrü Çağrı Öğüt")';
        $this->db(fn () => Customer::query()->whereKey($order->customer_id)->update(['display_name' => $name]));
        $today = now('Europe/Istanbul')->toDateString();

        $this->open("raporlar/ciro?bas={$today}&bit={$today}")->assertOk()->assertSee('1.028,80 TL');
        $response = $this->open("raporlar/ciro/indir/excel?bas={$today}&bit={$today}")->assertOk();
        $this->assertStringContainsString("rapor-ciro-{$today}.xlsx", (string) $response->headers->get('Content-Disposition'));
        $sheets = $this->sheets((string) $response->getContent());
        $this->assertSame(['Ciro (KDV hariç)', 1028.8], array_slice($sheets['Özet'][5], 0, 2));
        $customers = $sheets['Müşteriye göre'];
        $this->assertSame([$name, 1, 0, 1028.8, 1234.56], array_slice($customers[1], 0, 5));
        $this->assertSame(['Toplam', 1, 0, 1028.8, 1234.56], array_slice($customers[2], 0, 5));

        $pdf = $this->open("raporlar/ciro/indir/pdf?bas={$today}&bit={$today}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
        $html = $this->db(function () use ($today): string {
            $report = app(ReportCatalog::class)->find('ciro');
            $filters = new ReportFilters(ReportPeriod::of($today, $today), null, 'Merkez', true);

            return app(PdfExport::class)->html($report, $report->build($filters), $filters, 'İşletme');
        });
        $this->assertStringContainsString('1.028,80 TL', $html);
        $this->assertStringContainsString('Şükrü Çağrı Öğüt', $html);

        $logs = $this->db(fn () => ActivityLog::query()->where('event', 'report.exported')->orderBy('id')->get());
        $this->assertSame(['excel', 'pdf'], $logs->map(fn ($l) => $l->new_values['format'])->all());
        $this->assertSame(['ciro', $today], [$logs[0]->new_values['report'], $logs[0]->new_values['bas']]);
        $this->assertStringNotContainsString('Şükrü', $logs->map(fn ($l) => json_encode($l->new_values, JSON_UNESCAPED_UNICODE))->implode(' '));
    }

    public function test_long_reports_are_cut_on_screen_refused_as_pdf_and_complete_in_excel(): void
    {
        $order = $this->closedService('100');
        $this->db(function () use ($order): void {
            $db = DB::connection('tenant');
            $account = (array) $db->table('current_accounts')->where('customer_id', $order->customer_id)->first();
            $customer = (array) $db->table('customers')->where('id', $order->customer_id)->first();
            for ($i = 1; $i <= 1001; $i++) {
                $id = $db->table('customers')->insertGetId(['uuid' => (string) Str::uuid7(), 'customer_no' => "X{$i}", 'display_name' => "Müşteri {$i}"] + array_diff_key($customer, ['id' => 1, 'phone_reversed' => 1]));
                $accountId = $db->table('current_accounts')->insertGetId(['code' => "XC{$i}", 'customer_id' => $id, 'name' => "Müşteri {$i}", 'balance' => '10.00'] + array_diff_key($account, ['id' => 1]));
                $db->table('account_transactions')->insert(['current_account_id' => $accountId, 'transaction_date' => now(), 'transaction_type' => 'opening', 'debit' => '10', 'credit' => '0', 'balance_after' => '10', 'created_at' => now()]);
            }
        });

        $this->open('raporlar/alacak')->assertOk()->assertSee('10.110,00 TL')->assertSee('1.002 satırın ilk 200 tanesi');
        $this->open('raporlar/alacak/indir/pdf')->assertRedirect($this->panelUrl($this->tenant, 'raporlar/alacak'))->assertSessionHas('warning');
        $rows = $this->sheets((string) $this->open('raporlar/alacak/indir/excel')->assertOk()->getContent())['Borçlu müşteriler'];
        $this->assertCount(1002 + 2, $rows);
        $this->assertSame(['excel'], $this->db(fn () => ActivityLog::query()->where('event', 'report.exported')->get()->map(fn ($l) => $l->new_values['format'])->all()), 'Reddedilen PDF indirme sayılmaz.');
    }

    public function test_dashboard_cards_follow_permissions_and_match_reports(): void
    {
        $order = $this->closedService('1200');
        $this->collect($this->accountOf($order), '200')->assertSessionHasNoErrors();
        $late = $this->newService('34 GEC 01');
        $this->db(fn () => DB::connection('tenant')->table('service_orders')->where('id', $late->id)->update(['promised_at' => now()->subDays(2)]));

        $this->open('')->assertOk()->assertSeeInOrder(['Açık servis', '2', 'Teslime hazır', '1', 'Bugün söz verilen', '0', '1 servisin söz tarihi geçti', 'Bu ay ciro', '1.000,00 TL', 'Bugün tahsilat', '200,00 TL', 'Müşteri alacağı', '1.000,00 TL', 'Kritik stok', 'Son 6 ayın cirosu'])
            ->assertDontSee('sonraki sürümlerde');

        $this->loginAs('danisman', ['servis_danismani']);
        $this->open('')->assertOk()->assertSee('Açık servis')->assertDontSee('Bu ay ciro')->assertDontSee('Müşteri alacağı')->assertDontSee('1.000,00');
        $this->loginAs('depocu', ['depo']);
        $this->open('')->assertOk()->assertSee('Kritik stok')->assertDontSee('Bu ay ciro')->assertDontSee('Bugünkü randevular');
        $technician = $this->loginAs('usta', ['teknisyen']);
        $this->loginOwner();
        $this->addLine($late, ['description' => 'Fren', 'technician_id' => $technician->id])->assertSessionHasNoErrors();
        $this->loginAs('usta', ['teknisyen']);
        $this->open('')->assertOk()->assertSeeInOrder(['Size atanan açık servis', '1'])->assertDontSee('Teslime hazır')->assertDontSee('Bu ay ciro')->assertDontSee('duruma göre');

        // Askıdaki işletmede sahip raporları açmaya devam eder.
        $this->tenant->forceFill(['status' => TenantStatus::Suspended])->save();
        $this->post($this->panelUrl($this->tenant, 'cikis'));
        $this->loginOwner();
        $this->open('')->assertOk();
        $this->open('raporlar/ciro')->assertOk();
        $this->open('raporlar/ciro/indir/excel')->assertOk();
    }

    /** @return array<string, list<list<mixed>>> */
    private function sheets(string $content): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($path, $content);
        // Okuyucu "=" ile başlayan metni de formül sayar; gerçek formül hücresi dosyada <f> etiketiyle durur.
        $zip = new \ZipArchive;
        $zip->open($path);
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $this->assertStringNotContainsString('<f>', (string) $zip->getFromIndex($i));
        }
        $zip->close();
        $reader = new Reader;
        $reader->open($path);
        $sheets = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            $sheets[$sheet->getName()] = [];
            foreach ($sheet->getRowIterator() as $row) {
                if ($row->toArray() !== []) {
                    $sheets[$sheet->getName()][] = $row->toArray();
                }
            }
        }

        $reader->close();
        unlink($path);

        return $sheets;
    }
}
