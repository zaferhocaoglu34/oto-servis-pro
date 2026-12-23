<?php

namespace Tests\Feature\Service;

use App\Modules\Core\Enums\DocumentCategory;
use App\Modules\Core\Models\Document;
use App\Modules\Core\Support\TenantDocuments;
use App\Modules\Customer\Support\CustomerService;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vehicle\Models\Vehicle;
use App\Modules\Vehicle\Support\VehicleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

/**
 * Servis fotoğraf ve belgeleri: tür içerikten anlaşılır, fotoğraflar küçültülüp EXIF'siz JPEG'e çevrilir,
 * boyut ve adet sınırı uygulanır, dosya yalnız süreli imzalı bağlantıyla açılır, imza kabulde saklanır.
 */
class ServiceDocumentTest extends TestCase
{
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    /** 1x1 beyaz PNG */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4//8/AAX+Av4N70a4AAAAAElFTkSuQmCC';

    private Tenant $tenant;

    private ServiceOrder $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->provisionTenant('belgeoto');
        $this->panelLogin($this->tenant, $this->ownerOf($this->tenant)->email, self::OWNER_PASSWORD);
        $vehicle = $this->inTenant($this->tenant, function (): Vehicle {
            $customer = app(CustomerService::class)->create(['type' => 'individual', 'first_name' => 'Belge', 'last_name' => 'Sahibi', 'phone' => '+905321110001']);

            return app(VehicleService::class)->create($customer, ['plate' => '34BLG01']);
        });

        $this->post($this->panelUrl($this->tenant, 'servisler'), [
            'vehicle_mode' => 'existing', 'vehicle_id' => $vehicle->id, 'complaint' => 'Kaza onarımı', 'priority' => 'normal',
            'signature' => 'data:image/png;base64,'.self::PNG,
            'photos' => [UploadedFile::fake()->image('on.jpg', 3000, 1500)],
        ])->assertSessionHasNoErrors();

        $this->order = $this->inTenant($this->tenant, fn () => ServiceOrder::query()->with('inspection')->sole());
    }

    protected function tearDown(): void
    {
        if (isset($this->tenant)) {
            $this->inTenant($this->tenant, fn () => Storage::disk(TenantContext::DISK)->deleteDirectory('documents'));
        }

        parent::tearDown();
    }

    public function test_intake_photo_is_resized_and_signature_is_stored(): void
    {
        [$photo, $signature, $bytes] = $this->inTenant($this->tenant, function (): array {
            $photo = Document::query()->where('category', DocumentCategory::Photo->value)->sole();

            return [$photo, Document::query()->where('category', DocumentCategory::Signature->value)->sole(), Storage::disk(TenantContext::DISK)->get($photo->path)];
        });

        $this->assertSame('image/jpeg', $photo->mime_type);
        [$width, $height] = getimagesizefromstring($bytes);
        $this->assertSame([2000, 1000], [$width, $height]);
        $this->assertSame(hash('sha256', $bytes), $photo->checksum_sha256);
        $this->assertStringStartsWith('documents/', $photo->path);
        $this->assertSame($signature->id, $this->order->inspection->signature_document_id);
        $this->assertNotNull($this->inTenant($this->tenant, fn () => $this->order->inspection->signed_at));
        $this->assertSame(1, $this->inTenant($this->tenant, fn () => app(TenantDocuments::class)->countFor($this->order)), 'İmza dosya sınırına sayılmaz.');

        $this->get($this->panelUrl($this->tenant, "servisler/{$this->order->uuid}"))->assertOk()->assertSee('Müşteri imzası')->assertSee('signature=', false);
    }

    public function test_content_type_is_detected_from_the_file_not_its_name(): void
    {
        $this->post($this->panelUrl($this->tenant, "servisler/{$this->order->uuid}/dosyalar"), [
            'files' => [UploadedFile::fake()->createWithContent('arac.jpg', '<?php system($_GET["c"]); ?>')],
        ])->assertSessionHasErrors('file');

        $this->post($this->panelUrl($this->tenant, "servisler/{$this->order->uuid}/dosyalar"), [
            'files' => [UploadedFile::fake()->createWithContent('ekspertiz.png', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF")],
        ])->assertSessionHasNoErrors();

        $pdf = $this->inTenant($this->tenant, fn () => Document::query()->where('mime_type', 'application/pdf')->sole());
        $this->assertStringEndsWith('.pdf', $pdf->path);
        $this->assertSame(2, $this->inTenant($this->tenant, fn () => app(TenantDocuments::class)->countFor($this->order)));
    }

    public function test_size_and_count_limits(): void
    {
        $this->post($this->panelUrl($this->tenant, "servisler/{$this->order->uuid}/dosyalar"), [
            'files' => [UploadedFile::fake()->create('buyuk.pdf', 16 * 1024, 'application/pdf')],
        ])->assertSessionHasErrors('files.0');

        // Sınıra kadar kayıt doldurulur; bir sonraki yükleme reddedilir.
        $this->inTenant($this->tenant, function (): void {
            $rows = [];
            for ($i = 1; $i < TenantDocuments::MAX_PER_OWNER; $i++) {
                $rows[] = [
                    'uuid' => (string) Str::uuid7(), 'documentable_type' => $this->order->getMorphClass(), 'documentable_id' => $this->order->id,
                    'category' => 'photo', 'disk' => 'tenant', 'path' => "documents/yok/{$i}.jpg", 'original_name' => "{$i}.jpg",
                    'mime_type' => 'image/jpeg', 'size_bytes' => 1, 'checksum_sha256' => str_repeat('0', 64), 'created_at' => now(), 'updated_at' => now(),
                ];
            }
            DB::connection('tenant')->table('documents')->insert($rows);
        });

        $this->post($this->panelUrl($this->tenant, "servisler/{$this->order->uuid}/dosyalar"), [
            'files' => [UploadedFile::fake()->image('fazla.png', 50, 50)],
        ])->assertSessionHasErrors('file');
        $this->assertSame(TenantDocuments::MAX_PER_OWNER, $this->inTenant($this->tenant, fn () => app(TenantDocuments::class)->countFor($this->order)));
    }

    public function test_files_open_only_with_a_fresh_signed_link(): void
    {
        $photo = $this->inTenant($this->tenant, fn () => Document::query()->where('category', 'photo')->sole());
        $url = $this->inTenant($this->tenant, fn () => app(TenantDocuments::class)->temporaryUrl($photo));

        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith("\xFF\xD8", $response->streamedContent());

        $this->get($this->panelUrl($this->tenant, "belgeler/{$photo->uuid}"))->assertForbidden();
        $this->get($url.'x')->assertForbidden();

        $this->travel(6)->minutes();
        $this->get($url)->assertForbidden();
    }

    public function test_deleted_file_is_soft_deleted_and_logged(): void
    {
        $photo = $this->inTenant($this->tenant, fn () => Document::query()->where('category', 'photo')->sole());
        $signature = $this->inTenant($this->tenant, fn () => Document::query()->where('category', 'signature')->sole());

        $this->delete($this->panelUrl($this->tenant, "servisler/{$this->order->uuid}/dosyalar/{$signature->uuid}"))->assertNotFound();
        $this->delete($this->panelUrl($this->tenant, "servisler/{$this->order->uuid}/dosyalar/{$photo->uuid}"))->assertSessionHasNoErrors();

        $this->inTenant($this->tenant, fn () => $this->assertSoftDeleted($photo, connection: 'tenant'));
        $this->assertSame(0, $this->inTenant($this->tenant, fn () => app(TenantDocuments::class)->countFor($this->order)));
    }
}
