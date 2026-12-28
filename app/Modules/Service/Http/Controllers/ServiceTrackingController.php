<?php

namespace App\Modules\Service\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Support\ServiceReceipt;
use App\Modules\Service\Support\ServiceTracking;
use App\Modules\Service\Support\TrackingPage;
use App\Modules\Tenancy\Http\Middleware\IdentifyTenant;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Panelde müşteri takibi (Aşama 9): bağlantı oluşturma, yenileme, kapatma, QR kodlu takip kartı ve servis fişi PDF'i.
 * Bağlantı tutar içerdiği için yalnız servis.yonet izniyle görülür; teknisyen göremez.
 */
class ServiceTrackingController extends Controller
{
    public function __construct(
        private readonly ServiceTracking $tracking,
        private readonly TrackingPage $page,
        private readonly ServiceReceipt $receipts,
    ) {}

    public function store(Request $request, ServiceOrder $order): RedirectResponse
    {
        return $this->change($request, $order, fn (Employee $e) => $this->tracking->ensure($order, $e), 'Takip bağlantısı hazır.');
    }

    public function renew(Request $request, ServiceOrder $order): RedirectResponse
    {
        return $this->change($request, $order, fn (Employee $e) => $this->tracking->renew($order, $e), 'Yeni takip bağlantısı oluşturuldu; eskisi artık açılmaz.');
    }

    public function destroy(Request $request, ServiceOrder $order): RedirectResponse
    {
        return $this->change($request, $order, fn (Employee $e) => $this->tracking->revoke($order, $e), 'Takip bağlantısı kapatıldı.');
    }

    /** Müşteriye verilen küçük kart; iş emrinden ayrıdır, çünkü iş emri atölyeye gider. */
    public function card(Request $request, ServiceOrder $order): View|RedirectResponse
    {
        $this->assertVisible($request, $order);
        $order->load(['trackingLink', 'vehicle', 'branch']);
        $link = $order->trackingLink;

        if ($link === null || $link->revoked_at !== null || ServiceTracking::isExpired($order)) {
            return redirect()->route('panel.services.show', $order)->with('warning', 'Bu serviste açık takip bağlantısı yok.');
        }

        $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 2), new SvgImageBackEnd)))->writeString($this->tracking->url($link));

        return view('panel.services.tracking_card', [
            'order' => $order,
            'contact' => $this->page->contact($order),
            'qr' => 'data:image/svg+xml;base64,'.base64_encode($svg),
        ]);
    }

    public function receipt(Request $request, ServiceOrder $order): Response|RedirectResponse
    {
        $this->assertVisible($request, $order);

        if (! ServiceReceipt::isAvailable($order)) {
            return redirect()->route('panel.services.show', $order)->with('warning', 'Servis fişi, servis kapatıldıktan sonra (revizyon sürmüyorken) indirilebilir.');
        }

        return $this->receipts->download($order, IdentifyTenant::tenant($request)->display_name, withCustomer: true);
    }

    /** @param  callable(Employee): mixed  $action */
    private function change(Request $request, ServiceOrder $order, callable $action, string $message): RedirectResponse
    {
        $employee = $this->assertVisible($request, $order);

        try {
            $action($employee);
        } catch (BusinessRuleViolation $e) {
            return back()->withErrors(['service' => $e->getMessage()]);
        }

        return redirect()->route('panel.services.show', $order)->with('status', $message);
    }

    private function assertVisible(Request $request, ServiceOrder $order): Employee
    {
        /** @var Employee $employee */
        $employee = $request->attributes->get('employee');
        abort_unless($order->isVisibleTo($employee), 404);

        return $employee;
    }
}
