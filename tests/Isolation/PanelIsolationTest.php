<?php

namespace Tests\Isolation;

use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Customer\Models\Customer;
use App\Modules\Panel\Support\PanelSession;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Tenancy\Support\TenantCache;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vehicle\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\PathTraversalDetected;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/**
 * İşletme paneli üzerinden izolasyon: iki gerçek işletme açılır ve A'nın oturumu, kullanıcısı,
 * kayıt numaraları, önbelleği ve dosyaları B'de hiçbir şekilde kullanılamaz.
 * Bu set CI'da ayrı ve zorunlu adım olarak çalışır; tek sızıntı sürümü durdurur.
 */
class PanelIsolationTest extends TestCase
{
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = $this->provisionTenant('izolea', 'profesyonel');
        $this->b = $this->provisionTenant('izoleb', 'profesyonel');
    }

    public function test_session_of_tenant_a_is_rejected_and_logged_on_tenant_b(): void
    {
        $owner = $this->ownerOf($this->a);
        $this->panelLogin($this->a, $owner->email, self::OWNER_PASSWORD)->assertRedirect($this->panelUrl($this->a));
        $this->get($this->panelUrl($this->a))->assertOk();

        // Aynı tarayıcı oturumu B'nin adresine gider: oturum kapatılır, B'nin giriş sayfasına yönlenir.
        $this->get($this->panelUrl($this->b))->assertRedirect($this->panelUrl($this->b, 'giris'));
        $this->assertGuest('web');

        $audit = AuditLog::query()->where('event', 'auth.tenant_session_mismatch')->sole();
        $this->assertSame($this->b->id, $audit->tenant_id);
        $this->assertTrue($this->inTenant($this->b, fn () => ActivityLog::query()->where('event', 'auth.session_mismatch')->exists()));
        $this->assertFalse($this->inTenant($this->a, fn () => ActivityLog::query()->where('event', 'auth.session_mismatch')->exists()));
    }

    public function test_member_of_tenant_a_cannot_log_in_to_tenant_b(): void
    {
        $owner = $this->ownerOf($this->a);

        $this->panelLogin($this->b, $owner->email, self::OWNER_PASSWORD)->assertSessionHasErrors('email');
        $this->assertGuest('web');
        $this->assertTrue(AuditLog::query()->where('event', 'auth.foreign_tenant_login_attempt')->where('tenant_id', $this->b->id)->exists());

        // Oturum değeri B'ye çevrilmiş olsa bile B'de üyelik olmadığı için erişim yok.
        $this->actingAs($owner, 'web')->withSession([PanelSession::TENANT_KEY => $this->b->uuid])
            ->get($this->panelUrl($this->b))->assertRedirect($this->panelUrl($this->b, 'giris'));
        $this->assertGuest('web');
    }

    public function test_user_who_belongs_to_both_tenants_must_log_in_to_each_separately(): void
    {
        $shared = $this->addStaff($this->a, 'ortak@izole.example.test', ['servis_danismani']);
        $this->addStaff($this->b, 'ortak@izole.example.test', ['muhasebe']);

        $this->panelLogin($this->a, $shared->email, self::STAFF_PASSWORD)->assertRedirect($this->panelUrl($this->a));
        $this->get($this->panelUrl($this->b))->assertRedirect($this->panelUrl($this->b, 'giris'));

        // B'deki rolü (muhasebe) A'dakinden bağımsızdır.
        $this->panelLogin($this->b, $shared->email, self::STAFF_PASSWORD)->assertRedirect($this->panelUrl($this->b));
        $this->assertFalse($this->inTenant($this->b, fn () => Employee::query()->where('user_id', $shared->id)->sole()->hasRole('servis_danismani')));
    }

    public function test_record_ids_of_tenant_a_do_not_resolve_on_tenant_b(): void
    {
        $secret = $this->inTenant($this->a, fn () => Branch::query()->create(['code' => 'GIZLI', 'name' => 'A Gizli Şube', 'is_active' => true, 'is_default' => false]));

        $this->panelLogin($this->b, $this->ownerOf($this->b)->email, self::OWNER_PASSWORD)->assertRedirect($this->panelUrl($this->b));

        $this->get($this->panelUrl($this->b, "yonetim/subeler/{$secret->id}"))->assertNotFound();
        $this->put($this->panelUrl($this->b, "yonetim/subeler/{$secret->id}"), ['code' => 'X', 'name' => 'Ele geçir', 'is_active' => '1'])->assertNotFound();
        $this->get($this->panelUrl($this->b, 'yonetim/subeler'))->assertOk()->assertDontSee('A Gizli Şube');
        $this->post($this->panelUrl($this->b, 'sube-sec'), ['branch_id' => $secret->id])->assertForbidden();

        $this->assertSame('A Gizli Şube', $this->inTenant($this->a, fn () => Branch::query()->findOrFail($secret->id)->name));
    }

    public function test_every_protected_panel_route_rejects_guests_and_foreign_sessions(): void
    {
        $routes = collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => in_array('panel.auth', $route->gatherMiddleware(), true));

        $this->assertGreaterThan(20, $routes->count(), 'Korunan panel rotaları bulunamadı.');

        $outsider = $this->ownerOf($this->a);

        foreach ($routes as $route) {
            $method = collect($route->methods())->reject(fn (string $m): bool => $m === 'HEAD')->first();
            $url = $this->routeUrl($route, $this->b);
            $login = $this->panelUrl($this->b, 'giris');

            $this->call($method, $url)->assertRedirect($login);

            $this->actingAs($outsider, 'web')->withSession([PanelSession::TENANT_KEY => $this->a->uuid]);
            $this->call($method, $url)->assertRedirect($login);
            $this->assertGuest('web');
            $this->resetPanelSession();
        }

        $this->assertFalse(app(TenantContext::class)->check(), 'İstek sonrası işletme bağlamı açık kaldı.');
    }

    public function test_customers_and_vehicles_of_tenant_a_are_invisible_on_tenant_b(): void
    {
        // A'da müşteri ve araç; B'de aynı plaka ve telefonla ayrı kayıt açılabilmeli (benzersizlik işletme içinde).
        $this->panelLogin($this->a, $this->ownerOf($this->a)->email, self::OWNER_PASSWORD);
        $this->post($this->panelUrl($this->a, 'araclar'), [
            'owner_mode' => 'new',
            'new_customer' => ['type' => 'individual', 'first_name' => 'Gizli', 'last_name' => 'Amüşteri', 'phone' => '0532 000 11 22'],
            'plate' => '34 IZO 01',
        ])->assertSessionHasNoErrors();
        [$customer, $vehicle] = $this->inTenant($this->a, fn () => [Customer::query()->sole(), Vehicle::query()->sole()]);
        $this->post($this->panelUrl($this->a, 'cikis'));

        $this->panelLogin($this->b, $this->ownerOf($this->b)->email, self::OWNER_PASSWORD);

        $this->get($this->panelUrl($this->b, "musteriler/{$customer->uuid}"))->assertNotFound();
        $this->get($this->panelUrl($this->b, "musteriler/{$customer->uuid}/duzenle"))->assertNotFound();
        $this->post($this->panelUrl($this->b, "musteriler/{$customer->uuid}/anonimlestir"), ['confirm_no' => $customer->customer_no])->assertNotFound();
        $this->get($this->panelUrl($this->b, "araclar/{$vehicle->uuid}"))->assertNotFound();
        $this->delete($this->panelUrl($this->b, "araclar/{$vehicle->uuid}"))->assertNotFound();

        foreach (['34IZO', 'Gizli', '1122', 'M-000001'] as $term) {
            $this->getJson($this->panelUrl($this->b, 'ara?q='.urlencode($term)))->assertOk()
                ->assertJsonCount(0, 'customers')->assertJsonCount(0, 'vehicles');
        }
        $this->getJson($this->panelUrl($this->b, 'musteriler/bul?q=Gizli'))->assertOk()->assertJsonCount(0, 'data');
        $this->get($this->panelUrl($this->b, 'musteriler'))->assertOk()->assertDontSee('Amüşteri');

        // A'nın müşteri kimliğiyle B'de araç açma denemesi: B'de o kimlikte müşteri yok.
        $this->post($this->panelUrl($this->b, 'araclar'), ['owner_mode' => 'existing', 'customer_id' => $customer->id + 100, 'plate' => '34 IZO 02'])
            ->assertSessionHasErrors('customer_id');

        $this->post($this->panelUrl($this->b, 'araclar'), [
            'owner_mode' => 'new',
            'new_customer' => ['type' => 'individual', 'first_name' => 'Başka', 'last_name' => 'Bmüşteri', 'phone' => '0532 000 11 22'],
            'plate' => '34 IZO 01',
        ])->assertSessionHasNoErrors();

        $this->assertSame('M-000001', $this->inTenant($this->b, fn () => Customer::query()->sole()->customer_no));
        $this->assertSame(1, $this->inTenant($this->a, fn () => Vehicle::query()->count()));
        $this->assertSame('Gizli Amüşteri', $this->inTenant($this->a, fn () => Customer::query()->sole()->display_name));
    }

    public function test_reserved_subdomains_never_reach_the_tenant_panel(): void
    {
        $router = app('router');

        foreach ((array) config('platform.reserved_subdomains') as $reserved) {
            $request = Request::create('http://'.$reserved.'.'.config('platform.domain').'/giris');

            try {
                $name = (string) $router->getRoutes()->match($request)->getName();
            } catch (NotFoundHttpException) {
                $name = '';
            }

            $this->assertFalse(str_starts_with($name, 'panel.'), "{$reserved} alt alan adı işletme paneline düştü.");
        }
    }

    public function test_tenant_context_does_not_survive_between_requests(): void
    {
        $this->get($this->panelUrl($this->a, 'giris'))->assertOk()->assertSee('izolea.otoservispro.test/giris');
        $this->assertFalse(app(TenantContext::class)->check());
        $this->assertNull(config('database.connections.tenant.database'));

        $this->get($this->panelUrl($this->b, 'giris'))->assertOk()->assertSee('izoleb.otoservispro.test/giris')->assertDontSee('izolea.otoservispro.test');
        $this->assertFalse(app(TenantContext::class)->check());
    }

    public function test_tenant_cache_keys_and_files_do_not_cross_tenants(): void
    {
        $cache = app(TenantCache::class);

        $this->inTenant($this->a, function () use ($cache): void {
            $cache->put('panel.ozet', 'A verisi', 60);
            Storage::disk('tenant')->put('belgeler/a.txt', 'A dosyası');
        });

        $this->inTenant($this->b, function () use ($cache): void {
            $this->assertNull($cache->get('panel.ozet'));
            $this->assertFalse(Storage::disk('tenant')->exists('belgeler/a.txt'));
            $this->assertSame([], Storage::disk('tenant')->allFiles());

            // Üst klasöre çıkarak A'nın klasörüne ulaşma denemesi reddedilir.
            $this->assertThrows(
                fn () => Storage::disk('tenant')->get('../'.$this->a->uuid.'/belgeler/a.txt'),
                PathTraversalDetected::class,
            );
        });

        $this->assertSame('A verisi', $this->inTenant($this->a, fn () => $cache->get('panel.ozet')));

        // Bağlam yokken işletme diski ve önbelleği kullanılamaz.
        $this->assertThrows(fn () => Storage::disk('tenant')->exists('belgeler/a.txt'));
        $this->assertThrows(fn () => $cache->get('panel.ozet'));

        Storage::build(['driver' => 'local', 'root' => storage_path('app/tenants')])->deleteDirectory($this->a->uuid);
    }

    private function routeUrl(Route $route, Tenant $tenant): string
    {
        $path = preg_replace('/\{[^}]+\}/', '1', $route->uri()) ?? $route->uri();

        return $this->panelUrl($tenant, $path);
    }

    /** Oturumu bir sonraki tur için temizler. */
    private function resetPanelSession(): void
    {
        $this->app['session']->flush();
        $this->app['auth']->forgetGuards();
    }
}
