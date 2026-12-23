<?php

namespace Tests\Feature\Panel;

use App\Modules\Core\Enums\SettingType;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Support\CustomerSearch;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Vehicle\Support\VehicleSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/**
 * Genel arama: plaka, ad, telefon, müşteri no, TCKN ve şasi no; izinlere göre süzme; indeks kullanımı.
 */
class GlobalSearchTest extends TestCase
{
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->provisionTenant('aramaoto');
        $this->panelLogin($this->tenant, $this->ownerOf($this->tenant)->email, self::OWNER_PASSWORD);

        $this->post($this->panelUrl($this->tenant, 'musteriler'), [
            'type' => 'individual', 'first_name' => 'Şükrü', 'last_name' => 'Yıldırım', 'phone' => '0532 765 43 21', 'national_id' => '10000000146',
        ])->assertSessionHasNoErrors();
        $this->post($this->panelUrl($this->tenant, 'musteriler'), [
            'type' => 'corporate', 'company_name' => 'Çelik Taşımacılık Ltd.', 'phone' => '0216 111 22 33',
        ])->assertSessionHasNoErrors();

        $owner = $this->inTenant($this->tenant, fn () => Customer::query()->where('first_name', 'Şükrü')->sole());
        $this->post($this->panelUrl($this->tenant, 'araclar'), [
            'owner_mode' => 'existing', 'customer_id' => $owner->id, 'plate' => '34 SY 2024', 'vin' => 'WVWZZZ1JZXW000001',
        ])->assertSessionHasNoErrors();
    }

    public function test_search_finds_by_every_supported_key(): void
    {
        $cases = [
            '34SY' => '34 SY 2024',           // plaka öneki
            '34 sy 20' => '34 SY 2024',       // boşluklu, küçük harf
            'WVWZZZ1JZXW' => '34 SY 2024',    // şasi no öneki
            'şükrü' => 'Şükrü Yıldırım',      // Türkçe karakter, küçük harf
            'yıldı' => 'Şükrü Yıldırım',      // soyad öneki
            'Şükrü Yıl' => 'Şükrü Yıldırım',  // ad + soyad
            'çelik' => 'Çelik Taşımacılık',   // ünvan
            '4321' => 'Şükrü Yıldırım',       // telefonun son haneleri
            '0532 765 43 21' => 'Şükrü Yıldırım',
            'M-000001' => 'Şükrü Yıldırım',
            'm1' => 'Şükrü Yıldırım',
            '10000000146' => 'Şükrü Yıldırım', // TCKN tam eşleşme
        ];

        foreach ($cases as $term => $expected) {
            $this->get($this->panelUrl($this->tenant, 'ara?q='.urlencode($term)))->assertOk()->assertSee($expected);
        }

        $this->get($this->panelUrl($this->tenant, 'ara?q='.urlencode('ükrü')))->assertOk()->assertSee('Müşteri bulunamadı');
        $this->get($this->panelUrl($this->tenant, 'ara?q='.urlencode('1000000014')))->assertOk()->assertDontSee('Şükrü Yıldırım');

        $this->getJson($this->panelUrl($this->tenant, 'ara?q=34SY'))->assertOk()
            ->assertJsonPath('vehicles.0.label', '34 SY 2024')
            ->assertJsonCount(0, 'customers');

        $this->getJson($this->panelUrl($this->tenant, 'musteriler/bul?q=çelik'))->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_results_follow_permissions(): void
    {
        $this->post($this->panelUrl($this->tenant, 'cikis'));
        $this->inTenant($this->tenant, fn () => app(TenantSettings::class)->set(TenantSettings::TECHNICIAN_LOGIN, true, SettingType::Boolean, null));

        // Depo rolü müşteri ve araç göremez. Aşama 6'dan beri servis görüntüleme izniyle arama açıktır,
        // ama sonuçlarda müşteri ve araç yer almaz.
        $store = $this->addStaff($this->tenant, 'depo@aramaoto.example.test', ['depo']);
        $this->panelLogin($this->tenant, $store->email, self::STAFF_PASSWORD);
        $this->get($this->panelUrl($this->tenant))->assertOk()->assertSee('Genel arama');
        $this->getJson($this->panelUrl($this->tenant, 'ara?q=34SY'))->assertOk()
            ->assertJsonCount(0, 'customers')->assertJsonCount(0, 'vehicles');
        $this->get($this->panelUrl($this->tenant, 'musteriler/bul?q=şükrü'))->assertForbidden();
    }

    public function test_search_queries_use_indexes_on_ten_thousand_records(): void
    {
        $this->inTenant($this->tenant, function (): void {
            $db = DB::connection('tenant');
            $now = now();

            foreach (array_chunk(range(10, 10_009), 1000) as $chunk) {
                $db->table('customers')->insert(array_map(fn (int $i) => [
                    'uuid' => (string) Str::uuid7(), 'customer_no' => sprintf('M-%06d', $i), 'type' => 'individual',
                    'first_name' => 'Ad'.$i, 'last_name' => 'Soyad'.$i, 'display_name' => "Ad{$i} Soyad{$i}",
                    'phone' => sprintf('+90533%07d', $i), 'created_at' => $now, 'updated_at' => $now,
                ], $chunk));
            }

            $db->statement('ANALYZE TABLE customers');

            $customers = app(CustomerSearch::class);
            $vehicles = app(VehicleSearch::class);

            foreach (['5009' => 'phone_reversed', 'M-004321' => 'customer_no', '0533 000 43 21' => null, 'Soyad777' => null] as $term => $index) {
                $this->assertUsesIndex($customers->query($term), $term, $index);
            }

            $this->assertUsesIndex($vehicles->query('34SY'), '34SY', null);
            $this->assertSame(1, $customers->query('5009')->count());
        });
    }

    /** @param  Builder<Model>  $query */
    private function assertUsesIndex($query, string $term, ?string $index): void
    {
        $plan = DB::connection('tenant')->select('EXPLAIN '.$query->toRawSql());

        foreach ($plan as $row) {
            $this->assertNotSame('ALL', $row->type, "'{$term}' araması tablo taraması yapıyor: ".json_encode($plan));
            $this->assertNotNull($row->key, "'{$term}' araması indeks kullanmıyor: ".json_encode($plan));

            if ($index !== null) {
                $this->assertStringContainsString($index, (string) $row->key);
            }
        }
    }
}
