<?php

namespace App\Modules\Service\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Service\Support\ServiceReceipt;
use App\Modules\Service\Support\ServiceTracking;
use App\Modules\Service\Support\TrackingPage;
use App\Modules\Tenancy\Http\Middleware\IdentifyTenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;

/**
 * Müşterinin giriş yapmadan açtığı takip sayfası (Aşama 9). Oturum ve çerez yoktur, sayfa salt okunurdur.
 * Yanlış, süresi dolmuş, kapatılmış ve başka işletmeye ait kod aynı yanıtı alır.
 */
class TrackingController extends Controller
{
    private const MAX_INVALID_PER_MINUTE = 10;

    public function __construct(
        private readonly ServiceTracking $tracking,
        private readonly TrackingPage $page,
        private readonly ServiceReceipt $receipts,
    ) {}

    public function show(Request $request, string $token): Response
    {
        $order = $this->tracking->resolve($token);

        if ($order === null) {
            return $this->invalid($request);
        }

        if (! $this->isPublished($request)) {
            return $this->page('public.tracking.unavailable', ['contact' => $this->page->contact($order)]);
        }

        return $this->page('public.tracking.show', ['page' => $this->page->data($order), 'steps' => TrackingPage::STEPS, 'token' => $token]);
    }

    public function receipt(Request $request, string $token): Response
    {
        $order = $this->tracking->resolve($token);

        if ($order === null || ! $this->isPublished($request) || ! $this->page->offersReceipt($order)) {
            return $this->invalid($request);
        }

        return $this->protect($this->receipts->download($order, IdentifyTenant::tenant($request)->display_name, withCustomer: false));
    }

    /** Takip sayfası ayarla kapatılmışsa veya işletme askıda/iptalse müşteri yalnız iletişim bilgisi görür. */
    private function isPublished(Request $request): bool
    {
        return IdentifyTenant::tenant($request)->status === TenantStatus::Active && $this->page->isOpen();
    }

    /** Geçersiz denemeler IP başına sayılır; geçerli bağlantıyı açan müşteri bu sınırdan etkilenmez. */
    private function invalid(Request $request): Response
    {
        $key = 'takip-gecersiz|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_INVALID_PER_MINUTE)) {
            return $this->busy(['Retry-After' => RateLimiter::availableIn($key)]);
        }

        RateLimiter::hit($key);

        return $this->page('public.tracking.invalid', status: 404);
    }

    /**
     * Hız sınırı aşıldığında gösterilen sayfa; AppServiceProvider'daki takip sınırları da bunu kullanır.
     *
     * @param  array<string, mixed>  $headers
     */
    public function busy(array $headers): Response
    {
        $response = $this->page('public.tracking.busy', status: 429);
        $response->headers->add($headers);

        return $response;
    }

    /** @param  array<string, mixed>  $data */
    private function page(string $view, array $data = [], int $status = 200): Response
    {
        $response = $this->protect(response()->view($view, $data, $status));

        // Geliştirme sunucusu (Vite) stilleri betikle yükler; ilke yalnız derlenmiş dosyalarla uygulanır.
        if (! Vite::isRunningHot()) {
            $response->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'self'; img-src 'self' data:; font-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
        }

        return $response;
    }

    private function protect(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
