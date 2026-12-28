<?php

namespace App\Modules\Service\Support;

use App\Modules\Accounting\Support\PaymentService;
use App\Modules\Service\Enums\LineStatus;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Service\Models\ServiceOrder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use LogicException;

/**
 * Servis fişi PDF'i (Aşama 9). İstendiği anda kayıttan üretilir, dosya olarak saklanmaz: kapanmış servis kilitli
 * olduğu için içerik değişmez, revizyon tamamlanınca yeni tutar kendiliğinden gelir. Mali belge değildir.
 */
class ServiceReceipt
{
    public static function isAvailable(ServiceOrder $order): bool
    {
        return $order->closed_at !== null && $order->is_locked && $order->status !== ServiceStatus::Cancelled;
    }

    /** @param  bool  $withCustomer  Müşteri adı ve numarası; bağlantı başkasına iletilebileceği için takip sayfasında false. */
    public function download(ServiceOrder $order, string $businessName, bool $withCustomer): Response
    {
        return Pdf::loadHTML($this->html($order, $businessName, $withCustomer))->setPaper('a4')
            ->download('servis-fisi-'.$order->tracking_no.'.pdf');
    }

    public function html(ServiceOrder $order, string $businessName, bool $withCustomer): string
    {
        if (! self::isAvailable($order)) {
            throw new LogicException('Servis fişi yalnız kapanmış ve revizyonda olmayan serviste üretilir.');
        }

        $order->load(['vehicle.brand', 'vehicle.vehicleModel', 'customer', 'branch', 'items' => fn ($q) => $q->where('status', '!=', LineStatus::Cancelled->value), 'items.product.unit', 'items.unit']);

        return view('pdf.service-receipt', [
            'order' => $order,
            'businessName' => $businessName,
            'customer' => $withCustomer ? $order->customer : null,
            'branchAddress' => $order->branch === null ? null : TrackingPage::address($order->branch),
            'paid' => PaymentService::paidFor($order->id),
        ])->render();
    }
}
