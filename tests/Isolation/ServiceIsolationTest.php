<?php

namespace Tests\Isolation;

use App\Modules\Appointment\Models\Appointment;
use App\Modules\Core\Models\Document;
use App\Modules\Core\Support\TenantDocuments;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Models\ServiceOrderItem;
use App\Modules\Service\Models\ServiceTrackingLink;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vehicle\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/**
 * Servis, randevu ve servis dosyalarında işletme izolasyonu (Aşama 6): A'nın kayıtları ve imzalı dosya
 * bağlantıları B'de hiçbir şekilde açılmaz, aranamaz, değiştirilemez; takip numaraları işletmeye özeldir.
 */
class ServiceIsolationTest extends TestCase
{
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = $this->provisionTenant('servisizoa', 'profesyonel');
        $this->b = $this->provisionTenant('servisizob', 'profesyonel');
    }

    protected function tearDown(): void
    {
        foreach ([$this->a ?? null, $this->b ?? null] as $tenant) {
            if ($tenant !== null) {
                $this->inTenant($tenant, fn () => Storage::disk(TenantContext::DISK)->deleteDirectory('documents'));
            }
        }

        parent::tearDown();
    }

    public function test_services_appointments_and_files_of_tenant_a_never_open_on_tenant_b(): void
    {
        // A: servis + satır + fotoğraf + randevu
        $this->panelLogin($this->a, $this->ownerOf($this->a)->email, self::OWNER_PASSWORD);
        $vehicleA = $this->vehicle($this->a, '34 IZS 01');
        $this->post($this->panelUrl($this->a, 'servisler'), [
            'vehicle_mode' => 'existing', 'vehicle_id' => $vehicleA->id, 'complaint' => 'A işletmesinin gizli şikayeti', 'priority' => 'normal',
            'photos' => [UploadedFile::fake()->image('a.jpg', 100, 100)],
        ])->assertSessionHasNoErrors();
        $order = $this->inTenant($this->a, fn () => ServiceOrder::query()->sole());
        $this->post($this->panelUrl($this->a, "servisler/{$order->uuid}/satirlar"), ['line_type' => 'labor', 'description' => 'A satırı', 'quantity' => '1'])->assertSessionHasNoErrors();
        $this->post($this->panelUrl($this->a, 'randevular'), ['contact_name' => 'A Randevulu', 'starts_at' => '2026-12-28T10:00', 'duration_minutes' => 60])->assertSessionHasNoErrors();
        [$line, $document, $appointment] = $this->inTenant($this->a, fn () => [ServiceOrderItem::query()->sole(), Document::query()->sole(), Appointment::query()->sole()]);
        $signedForA = $this->inTenant($this->a, fn () => app(TenantDocuments::class)->temporaryUrl($document));
        $this->get($signedForA)->assertOk();
        $this->post($this->panelUrl($this->a, 'cikis'));

        // B: sahibi giriş yapar ve A'nın her kaydını dener.
        $this->panelLogin($this->b, $this->ownerOf($this->b)->email, self::OWNER_PASSWORD);

        $this->get($this->panelUrl($this->b, "servisler/{$order->uuid}"))->assertNotFound();
        $this->get($this->panelUrl($this->b, "servisler/{$order->uuid}/yazdir"))->assertNotFound();
        $this->get($this->panelUrl($this->b, "servisler/{$order->uuid}/duzenle"))->assertNotFound();
        $this->post($this->panelUrl($this->b, "servisler/{$order->uuid}/durum"), ['to' => 'cancelled', 'reason' => 'x', 'lock_version' => 0])->assertNotFound();
        $this->post($this->panelUrl($this->b, "servisler/{$order->uuid}/satirlar"), ['line_type' => 'part', 'description' => 'x', 'quantity' => '1'])->assertNotFound();
        $this->delete($this->panelUrl($this->b, "servisler/{$order->uuid}/satirlar/{$line->id}"))->assertNotFound();
        $this->post($this->panelUrl($this->b, "servisler/{$order->uuid}/dosyalar"), ['files' => [UploadedFile::fake()->image('b.jpg', 10, 10)]])->assertNotFound();
        $this->delete($this->panelUrl($this->b, "servisler/{$order->uuid}/dosyalar/{$document->uuid}"))->assertNotFound();
        $this->get($this->panelUrl($this->b, "randevular/{$appointment->id}/duzenle"))->assertNotFound();
        $this->get($this->panelUrl($this->b, "servisler/yeni?randevu={$appointment->id}"))->assertNotFound();

        // A'nın imzalı bağlantısı B'nin adresinde geçersizdir; B için imzalansa bile belge B'de yoktur.
        $foreignHost = str_replace($this->a->subdomain.'.', $this->b->subdomain.'.', $signedForA);
        // Belge B'de bulunmadığı için bağlama aşamasında 404 döner; imza da geçersizdir (403). İkisi de sızıntısızdır.
        $this->assertContains($this->get($foreignHost)->getStatusCode(), [403, 404]);
        $resigned = URL::temporarySignedRoute('panel.documents.show', now()->addMinutes(5), ['document' => $document->uuid, 'subdomain' => $this->b->subdomain]);
        $this->get($resigned)->assertNotFound();

        // Arama ve listeler
        foreach ([$order->tracking_no, '1', '34IZS'] as $term) {
            $this->getJson($this->panelUrl($this->b, 'ara?q='.urlencode($term)))->assertOk()->assertJsonCount(0, 'services')->assertJsonCount(0, 'vehicles');
        }
        $this->get($this->panelUrl($this->b, 'servisler?gorunum=tablo&kapali=1'))->assertOk()->assertDontSee($order->tracking_no)->assertDontSee('34 IZS 01');
        $this->get($this->panelUrl($this->b, 'randevular?tarih=2026-12-28'))->assertOk()->assertDontSee('A Randevulu');
        $this->getJson($this->panelUrl($this->b, 'servisler/arac-bul?plaka=34IZS01'))->assertOk()->assertJsonPath('found', false);

        // A'nın araç kimliğiyle B'de servis açılamaz.
        $this->post($this->panelUrl($this->b, 'servisler'), ['vehicle_mode' => 'existing', 'vehicle_id' => $vehicleA->id + 100, 'complaint' => 'x', 'priority' => 'normal'])
            ->assertSessionHasErrors('vehicle_id');

        // B'nin takip numaraları kendi sayacından başlar; A'nın dosyası B'nin diskinde görünmez.
        $vehicleB = $this->vehicle($this->b, '34 IZS 01');
        $this->post($this->panelUrl($this->b, 'servisler'), ['vehicle_mode' => 'existing', 'vehicle_id' => $vehicleB->id, 'complaint' => 'B', 'priority' => 'normal'])->assertSessionHasNoErrors();
        $this->assertSame($order->tracking_no, $this->inTenant($this->b, fn () => ServiceOrder::query()->sole()->tracking_no));
        $this->assertFalse($this->inTenant($this->b, fn () => Storage::disk(TenantContext::DISK)->exists($document->path)));
        $this->assertTrue($this->inTenant($this->a, fn () => Storage::disk(TenantContext::DISK)->exists($document->path)));
        $this->assertStringContainsString('tenants/'.$this->a->uuid.'/', $this->inTenant($this->a, fn () => Storage::disk(TenantContext::DISK)->path($document->path)));

        // A'daki kayıtlar değişmedi.
        $this->assertSame('A işletmesinin gizli şikayeti', $this->inTenant($this->a, fn () => ServiceOrder::query()->sole()->complaint));
        $this->assertSame(1, $this->inTenant($this->a, fn () => ServiceOrderItem::query()->count()));
        $this->assertSame(1, $this->inTenant($this->a, fn () => Document::query()->count()));
    }

    public function test_tracking_link_of_tenant_a_never_opens_on_tenant_b(): void
    {
        $tokens = [];
        foreach ([$this->a, $this->b] as $tenant) {
            $this->panelLogin($tenant, $this->ownerOf($tenant)->email, self::OWNER_PASSWORD);
            $vehicle = $this->vehicle($tenant, '34 IZT 01');
            $this->post($this->panelUrl($tenant, 'servisler'), ['vehicle_mode' => 'existing', 'vehicle_id' => $vehicle->id, 'complaint' => 'Bakım', 'priority' => 'normal'])->assertSessionHasNoErrors();
            $tokens[$tenant->id] = $this->inTenant($tenant, fn () => ServiceTrackingLink::query()->sole()->token);
            $this->post($this->panelUrl($tenant, 'cikis'));
        }

        $this->get($this->panelUrl($this->a, 'takip/'.$tokens[$this->a->id]))->assertOk()->assertSee($this->a->display_name);
        $unknown = $this->get($this->panelUrl($this->b, 'takip/'.str_repeat('X', 40)))->assertNotFound()->getContent();

        foreach (['', '/fis'] as $suffix) {
            $foreign = $this->get($this->panelUrl($this->b, 'takip/'.$tokens[$this->a->id].$suffix))->assertNotFound();
            $this->assertSame($unknown, $foreign->getContent(), 'Başka işletmenin kodu, var olmayan koddan ayırt edilememeli.');
        }
        $this->get($this->panelUrl($this->b, 'takip/'.$tokens[$this->b->id]))->assertOk()->assertSee($this->b->display_name);
        $this->assertFalse(app(TenantContext::class)->check());
    }

    private function vehicle(Tenant $tenant, string $plate): Vehicle
    {
        $this->post($this->panelUrl($tenant, 'araclar'), [
            'owner_mode' => 'new',
            'new_customer' => ['type' => 'individual', 'first_name' => 'Izo', 'last_name' => 'Müşteri', 'phone' => '0532 000 99 88'],
            'plate' => $plate,
        ])->assertSessionHasNoErrors();

        return $this->inTenant($tenant, fn () => Vehicle::query()->sole());
    }
}
