<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Enums\DocumentCategory;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Document;
use App\Modules\Core\Models\Employee;
use App\Modules\Tenancy\TenantContext;
use GdImage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * İşletme belgeleri: fotoğraf, PDF ve imza. Dosyalar "tenant" diskinde (işletmenin kendi klasörü)
 * tahmin edilemez adlarla saklanır; yalnız süreli imzalı panel bağlantısıyla açılır.
 *
 * Kurallar (Aşama 6 planı, 6. karar): JPEG, PNG, WebP fotoğraf ve PDF; dosya başına 15 MB, kayıt başına
 * 40 dosya. Fotoğraflar uzun kenarı 2000 piksele küçültülüp JPEG olarak yeniden yazılır; orijinal ve
 * EXIF bilgisi (konum dahil) saklanmaz. Tür, uzantıdan değil dosyanın içeriğinden belirlenir.
 */
class TenantDocuments
{
    public const MAX_BYTES = 15 * 1024 * 1024;

    public const MAX_PER_OWNER = 40;

    public const MAX_EDGE = 2000;

    public const LINK_MINUTES = 5;

    private const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    private const PDF = 'application/pdf';

    public function __construct(private readonly ActivityLogger $activity) {}

    /** Yüklenen fotoğraf veya PDF'i kaydeder. Sahip kaydın satırı çağıran tarafta kilitlenmiş olmalıdır. */
    public function storeUpload(Model $owner, UploadedFile $file, ?Employee $actor = null): Document
    {
        if (! $file->isValid()) {
            throw new BusinessRuleViolation('Dosya yüklenemedi, lütfen tekrar deneyin.', 'file');
        }

        if ($file->getSize() > self::MAX_BYTES) {
            throw new BusinessRuleViolation('Dosya en fazla 15 MB olabilir.', 'file');
        }

        $binary = (string) file_get_contents($file->getRealPath());
        $mime = $this->sniff($binary);

        if ($mime === self::PDF) {
            return $this->write($owner, $binary, 'pdf', self::PDF, DocumentCategory::Other, $file->getClientOriginalName(), $actor);
        }

        if (! in_array($mime, self::IMAGE_TYPES, true)) {
            throw new BusinessRuleViolation('Yalnız JPEG, PNG, WebP fotoğraf veya PDF belge yüklenebilir.', 'file');
        }

        $jpeg = $this->normalizeImage($binary, $mime);

        return $this->write($owner, $jpeg, 'jpg', 'image/jpeg', DocumentCategory::Photo, $file->getClientOriginalName(), $actor);
    }

    /** Tabletteki imza alanından gelen "data:image/png;base64,…" değerini PNG belge olarak kaydeder. */
    public function storeSignature(Model $owner, string $dataUrl, ?Employee $actor = null): Document
    {
        if (! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            throw new BusinessRuleViolation('İmza okunamadı, lütfen yeniden imzalatın.', 'signature');
        }

        $binary = (string) base64_decode($m[1], true);

        if ($binary === '' || strlen($binary) > 2 * 1024 * 1024 || $this->sniff($binary) !== 'image/png' || @imagecreatefromstring($binary) === false) {
            throw new BusinessRuleViolation('İmza okunamadı, lütfen yeniden imzalatın.', 'signature');
        }

        return $this->write($owner, $binary, 'png', 'image/png', DocumentCategory::Signature, 'imza.png', $actor, countsTowardLimit: false);
    }

    /** Belge yumuşak silinir; dosya saklama süresine bağlıdır, hemen silinmez. */
    public function delete(Document $document, ?Employee $actor = null): void
    {
        $document->delete();
        $this->activity->log('document.deleted', $document, null, ['category' => $document->category->value, 'name' => $document->original_name], $actor);
    }

    /** Panelde açılacak, birkaç dakika geçerli imzalı bağlantı. */
    public function temporaryUrl(Document $document): string
    {
        return URL::temporarySignedRoute('panel.documents.show', now()->addMinutes(self::LINK_MINUTES), ['document' => $document->uuid]);
    }

    /** @return resource|null */
    public function readStream(Document $document)
    {
        return Storage::disk(TenantContext::DISK)->readStream($document->path);
    }

    public function countFor(Model $owner): int
    {
        return Document::query()
            ->where('documentable_type', $owner->getMorphClass())
            ->where('documentable_id', $owner->getKey())
            ->where('category', '!=', DocumentCategory::Signature->value)
            ->count();
    }

    private function write(Model $owner, string $binary, string $extension, string $mime, DocumentCategory $category, string $originalName, ?Employee $actor, bool $countsTowardLimit = true): Document
    {
        if ($countsTowardLimit && $this->countFor($owner) >= self::MAX_PER_OWNER) {
            throw new BusinessRuleViolation('Bu kayda en fazla '.self::MAX_PER_OWNER.' dosya eklenebilir.', 'file');
        }

        $uuid = (string) Str::uuid7();
        // Yol işletme diskinin içinde kalır; adı kullanıcı girdisinden gelmez.
        $path = 'documents/'.now()->format('Y/m').'/'.$uuid.'.'.$extension;

        Storage::disk(TenantContext::DISK)->put($path, $binary);

        try {
            // uuid dosya adıyla aynı olsun diye açıkça verilir (Document::$fillable'da yok).
            $document = (new Document)->forceFill([
                'uuid' => $uuid,
                'documentable_type' => $owner->getMorphClass(),
                'documentable_id' => $owner->getKey(),
                'category' => $category,
                'disk' => TenantContext::DISK,
                'path' => $path,
                'original_name' => $this->safeName($originalName, $extension),
                'mime_type' => $mime,
                'size_bytes' => strlen($binary),
                'checksum_sha256' => hash('sha256', $binary),
                'uploaded_by' => $actor?->id,
            ]);
            $document->save();
        } catch (\Throwable $e) {
            // Kayıt yazılamazsa dosya da kalmaz.
            Storage::disk(TenantContext::DISK)->delete($path);

            throw $e;
        }

        $this->activity->log('document.uploaded', $owner, null, ['document' => $document->uuid, 'category' => $category->value], $actor);

        return $document;
    }

    private function sniff(string $binary): ?string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($binary);

        return is_string($mime) ? $mime : null;
    }

    /** Fotoğrafı yönüne göre çevirir, uzun kenarı en fazla 2000 piksele indirir ve JPEG olarak yeniden yazar. */
    private function normalizeImage(string $binary, string $mime): string
    {
        $image = @imagecreatefromstring($binary);

        if (! $image instanceof GdImage) {
            throw new BusinessRuleViolation('Fotoğraf okunamadı; dosya bozuk olabilir.', 'file');
        }

        if ($mime === 'image/jpeg') {
            $image = $this->applyExifOrientation($image, $binary);
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, self::MAX_EDGE / max($width, $height));

        if ($scale < 1) {
            $resized = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), IMG_BICUBIC);
            $image = $resized instanceof GdImage ? $resized : $image;
        }

        // Saydam PNG/WebP beyaz zemine oturtulur (JPEG saydamlık taşımaz).
        $canvas = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        ob_start();
        imagejpeg($canvas, null, 85);

        return (string) ob_get_clean();
    }

    private function applyExifOrientation(GdImage $image, string $binary): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($binary));
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        return $rotated instanceof GdImage ? $rotated : $image;
    }

    private function safeName(string $name, string $extension): string
    {
        $base = pathinfo($name, PATHINFO_FILENAME);
        $base = trim((string) preg_replace('/[^\pL\pN ._-]+/u', '', $base)) ?: 'dosya';

        return mb_substr($base, 0, 200).'.'.$extension;
    }
}
