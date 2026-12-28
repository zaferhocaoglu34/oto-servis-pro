<?php

namespace App\Modules\Service\Support;

use App\Modules\Accounting\Support\PaymentService;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Support\Decimal;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Service\Enums\ApprovalStatus;
use App\Modules\Service\Enums\LineStatus;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Service\Models\ServiceApproval;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Models\ServiceOrderItem;
use Illuminate\Support\Collection;

/**
 * Müşterinin takip sayfasında görebileceği bilgiler (Aşama 9). Sayfaya model değil, yalnız buradaki dizi gider:
 * servise sonradan eklenen bir alan kendiliğinden müşteriye görünmez. Müşteri adı, telefon, şasi no, şikayet,
 * arıza tespiti, iç not, teknisyen, maliyet ve iptal gerekçesi bu diziye girmez.
 */
class TrackingPage
{
    public const STEPS = ['Kabul', 'İşlem', 'Hazır', 'Teslim'];

    private const TIMEZONE = 'Europe/Istanbul';

    public function __construct(private readonly TenantSettings $settings) {}

    public function isOpen(): bool
    {
        return $this->settings->bool(TenantSettings::TRACKING_ENABLED, true);
    }

    public function showsAmounts(): bool
    {
        return $this->settings->bool(TenantSettings::TRACKING_SHOWS_AMOUNTS, true);
    }

    /** Takip sayfasından servis fişi inebilir mi: tutarlar müşteriye açık ve servis kapanmış, revizyonda değil. */
    public function offersReceipt(ServiceOrder $order): bool
    {
        return $this->showsAmounts() && ServiceReceipt::isAvailable($order);
    }

    /** @return array{name: string|null, address: string|null, phone: string|null, tel: string|null} */
    public function contact(ServiceOrder $order): array
    {
        $branch = $order->branch;

        return [
            'name' => $branch?->name,
            'address' => $branch instanceof Branch ? self::address($branch) : null,
            'phone' => $branch?->phone,
            'tel' => $branch?->phone === null ? null : preg_replace('/[^0-9+]/', '', $branch->phone),
        ];
    }

    /** @return array<string, mixed> */
    public function data(ServiceOrder $order): array
    {
        $order->loadMissing(['vehicle.brand', 'vehicle.vehicleModel', 'branch']);
        $cancelled = $order->status === ServiceStatus::Cancelled;

        /** @var Collection<int, ServiceOrderItem> $lines */
        $lines = $cancelled ? collect() : $order->items()->with(['product.unit', 'unit'])->where('status', LineStatus::Approved->value)->get()->toBase();

        return [
            'tracking_no' => $order->tracking_no,
            'plate' => $order->vehicle?->plateForDisplay(),
            'vehicle' => $order->vehicle === null ? null : trim(implode(' ', array_filter([$order->vehicle->brand?->name, $order->vehicle->vehicleModel?->name]))),
            'headline' => $this->headline($order->status),
            'step' => $this->step($order->status),
            'note' => $this->note($order),
            'approval' => $this->approval($order),
            'finished' => in_array($order->status, [ServiceStatus::Ready, ServiceStatus::Delivered], true),
            'lines' => $lines->map(fn (ServiceOrderItem $line) => [
                'description' => $line->description,
                'quantity' => trim($line->quantityForDisplay().' '.($line->unit->name ?? $line->product->unit->name ?? '')),
            ])->values()->all(),
            'amount' => $this->amount($order, $lines),
            'receipt' => $this->offersReceipt($order),
            'contact' => $this->contact($order),
        ];
    }

    public static function address(Branch $branch): ?string
    {
        return trim(implode(', ', array_filter([$branch->address, implode(' / ', array_filter([$branch->district, $branch->city]))]))) ?: null;
    }

    private function headline(ServiceStatus $status): string
    {
        return match ($status) {
            ServiceStatus::Received => 'Aracınız kabul edildi',
            ServiceStatus::Diagnosing => 'Aracınız inceleniyor',
            ServiceStatus::AwaitingApproval => 'Onayınız bekleniyor',
            ServiceStatus::InProgress => 'Aracınızda çalışılıyor',
            ServiceStatus::WaitingParts => 'Parça bekleniyor',
            ServiceStatus::QualityCheck => 'Son kontroller yapılıyor',
            ServiceStatus::Ready => 'Aracınız teslime hazır',
            ServiceStatus::Delivered => 'Aracınız teslim edildi',
            ServiceStatus::Cancelled => 'Servis kaydı iptal edildi',
        };
    }

    /** Müşteriye gösterilen adımın sırası; iptalde adımlar gösterilmez. */
    private function step(ServiceStatus $status): ?int
    {
        return match ($status) {
            ServiceStatus::Received => 0,
            ServiceStatus::Diagnosing, ServiceStatus::AwaitingApproval, ServiceStatus::InProgress,
            ServiceStatus::WaitingParts, ServiceStatus::QualityCheck => 1,
            ServiceStatus::Ready => 2,
            ServiceStatus::Delivered => 3,
            ServiceStatus::Cancelled => null,
        };
    }

    private function note(ServiceOrder $order): ?string
    {
        return match (true) {
            $order->status === ServiceStatus::Cancelled => 'Bilgi için servisi arayın.',
            $order->status === ServiceStatus::Delivered => 'Teslim tarihi: '.$order->delivered_at?->timezone(self::TIMEZONE)->format('d.m.Y H:i'),
            $order->status === ServiceStatus::Ready => 'Şubemizden teslim alabilirsiniz.',
            $order->promised_at === null => null,
            $order->promised_at->isPast() => 'Teslim zamanı güncelleniyor, servisi arayabilirsiniz.',
            default => 'Tahmini teslim: '.$order->promised_at->timezone(self::TIMEZONE)->format('d.m.Y H:i'),
        };
    }

    /** @return array{description: string, amount: string|null}|null */
    private function approval(ServiceOrder $order): ?array
    {
        if ($order->status !== ServiceStatus::AwaitingApproval) {
            return null;
        }

        $approval = ServiceApproval::query()->where('service_order_id', $order->id)->where('status', ApprovalStatus::Pending->value)->latest('id')->first();

        return $approval === null ? null : [
            'description' => $approval->description,
            'amount' => $this->showsAmounts() && ! Decimal::isZero((string) $approval->amount) ? (string) $approval->amount : null,
        ];
    }

    /**
     * Tutar bölümü: estimate (kapanış öncesi toplam), preparing (fiyatsız satır var), final (kesin), updating (revizyon).
     * Müşterinin cari borcu ve "kalan" tutar bilerek verilmez: tahsilat servise bağlanmadan da girilebilir.
     *
     * @param  Collection<int, ServiceOrderItem>  $lines
     * @return array{state: string, total?: string, discount?: string|null, paid?: string|null}|null
     */
    private function amount(ServiceOrder $order, Collection $lines): ?array
    {
        if (! $this->showsAmounts() || $order->status === ServiceStatus::Cancelled) {
            return null;
        }

        if ($order->isUnderRevision()) {
            return ['state' => 'updating'];
        }

        if ($order->closed_at !== null) {
            $paid = PaymentService::paidFor($order->id);

            return [
                'state' => 'final',
                'total' => (string) $order->grand_total,
                'discount' => Decimal::isZero((string) $order->discount_total) ? null : (string) $order->discount_total,
                'paid' => Decimal::isZero($paid) ? null : $paid,
            ];
        }

        // Fiyatlandırma gelmeden önce teslim edilmiş servisin tutarı hiç kesinleşmemiştir.
        if ($lines->isEmpty() || $order->status === ServiceStatus::Delivered) {
            return null;
        }

        if ($lines->contains(fn (ServiceOrderItem $line) => Decimal::isZero((string) $line->unit_price))) {
            return ['state' => 'preparing'];
        }

        return ['state' => 'estimate', 'total' => $lines->reduce(fn (string $sum, ServiceOrderItem $line) => Decimal::add($sum, (string) $line->line_total, 2), '0.00')];
    }
}
