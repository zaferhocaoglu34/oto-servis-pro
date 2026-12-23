<?php

namespace App\Modules\Service\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Enums\DocumentCategory;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Document;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\TenantDocuments;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Support\ServicePermissions;
use App\Modules\Service\Support\ServiceStateMachine;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Servis fotoğraf ve belgeleri. Yükleme servis kaydını kilitler (dosya sayısı sınırı yarışsız denetlenir).
 * Açma yalnız süreli imzalı bağlantıyla ve servisi görebilen personele yapılır.
 */
class ServiceDocumentController extends Controller
{
    public function __construct(
        private readonly TenantDocuments $documents,
        private readonly ServiceStateMachine $machine,
    ) {}

    public function store(Request $request, ServiceOrder $order): RedirectResponse
    {
        $employee = $this->actor($request);
        abort_unless($order->isVisibleTo($employee), 404);

        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => ['file', 'max:'.(TenantDocuments::MAX_BYTES / 1024)],
        ], ['files.*.max' => 'Dosya en fazla 15 MB olabilir.'], ['files' => 'dosya']);

        $errors = [];
        $stored = 0;

        foreach ((array) $request->file('files') as $file) {
            try {
                DB::connection(TenantContext::CONNECTION)->transaction(function () use ($order, $file, $employee): void {
                    $this->machine->lock($order);
                    $this->documents->storeUpload($order, $file, $employee);
                });
                $stored++;
            } catch (BusinessRuleViolation $e) {
                $errors[] = $file->getClientOriginalName().': '.$e->getMessage();
            }
        }

        $response = back()->with('status', $stored > 0 ? "{$stored} dosya eklendi." : null);

        return $errors === [] ? $response : $response->withErrors(['file' => implode(' ', $errors)]);
    }

    public function destroy(Request $request, ServiceOrder $order, Document $document): RedirectResponse
    {
        $employee = $this->actor($request);
        abort_unless($order->isVisibleTo($employee), 404);
        abort_unless($this->belongsTo($document, $order) && $document->category !== DocumentCategory::Signature, 404);

        if (! ServicePermissions::manages($employee) && $document->uploaded_by !== $employee->id) {
            return back()->withErrors(['file' => 'Yalnız kendi yüklediğiniz dosyayı silebilirsiniz.']);
        }

        $this->documents->delete($document, $employee);

        return back()->with('status', 'Dosya silindi.');
    }

    /** İmzalı ve süreli bağlantı (signed middleware) + servisi görme yetkisi. */
    public function show(Request $request, Document $document): StreamedResponse
    {
        $owner = $document->documentable;
        abort_unless($owner instanceof ServiceOrder && $owner->isVisibleTo($this->actor($request)), 404);

        $stream = $this->documents->readStream($document);
        abort_if($stream === null, 404);

        return response()->stream(function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $document->mime_type,
            'Content-Length' => (string) $document->size_bytes,
            'Content-Disposition' => 'inline; filename="'.addcslashes($document->original_name, '"\\').'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    private function belongsTo(Document $document, ServiceOrder $order): bool
    {
        return $document->documentable_type === $order->getMorphClass() && (int) $document->documentable_id === $order->id;
    }

    private function actor(Request $request): Employee
    {
        /** @var Employee */
        return $request->attributes->get('employee');
    }
}
