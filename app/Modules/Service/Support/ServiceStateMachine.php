<?php

namespace App\Modules\Service\Support;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\DocumentNumbers;
use App\Modules\Inventory\Support\ServiceStock;
use App\Modules\Service\Enums\ApprovalStatus;
use App\Modules\Service\Enums\LineStatus;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Service\Events\ServiceStatusChanged;
use App\Modules\Service\Models\ServiceApproval;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Models\ServiceOrderItem;
use App\Modules\Service\Models\ServiceOrderStatusHistory;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vehicle\Support\VehicleService;
use Illuminate\Support\Facades\DB;

/**
 * Servis durum makinesi. Her geçiş servis satırını kilitler, izin verilen geçiş mi diye kilit altında
 * bakar; durum, geçmiş, işlem günlüğü ve yan kayıtlar (km, satır onayı) aynı transaction'da yazılır.
 * Kilit sırası: servis kaydı → araç; mali işlemde servis kaydı → ürün → depo bakiyesi → cari hesap → kasa.
 */
class ServiceStateMachine
{
    public const KM_SOURCE = 'service_order';

    public function __construct(
        private readonly VehicleService $vehicles,
        private readonly ActivityLogger $activity,
        private readonly ServiceStock $stock,
        private readonly ServicePricing $pricing,
        private readonly ServiceClosing $closing,
        private readonly DocumentNumbers $numbers,
    ) {}

    /**
     * @param  int|null  $expectedVersion  Formu açtığındaki lock_version; farklıysa başka biri değiştirmiştir.
     * @param  array<string, mixed>  $data  Duruma özel bilgi: reason (iptal, geri alma), note, delivered_to_name, delivery_km, confirm_km_rollback,
     *                                      confirm_zero_price ve expected_total (kapanış), collection_* (teslimde tahsilat).
     */
    public function transition(ServiceOrder $order, ServiceStatus $to, Employee $actor, ?int $expectedVersion, array $data = []): ServiceOrder
    {
        // Teslimde tahsilat alınabilir; numara sayacı iş transaction'ından önce hazırlanır.
        if ($to === ServiceStatus::Delivered) {
            $this->numbers->prepare('payment');
        }

        return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($order, $to, $actor, $expectedVersion, $data): ServiceOrder {
            $locked = $this->lock($order, $expectedVersion);

            if (! ServicePermissions::mayEnter($actor, $to, $locked->status)) {
                throw new BusinessRuleViolation('Bu durum değişikliği için yetkiniz yok.');
            }

            $this->applyLocked($locked, $to, $actor, $data);
            $order->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }

    /** Servis satırını kilitler ve sürümü denetler. Açık bir transaction içinde çağrılmalıdır. */
    public function lock(ServiceOrder $order, ?int $expectedVersion = null): ServiceOrder
    {
        $locked = ServiceOrder::query()->lockForUpdate()->findOrFail($order->id);

        if ($expectedVersion !== null && $locked->lock_version !== $expectedVersion) {
            throw new BusinessRuleViolation('Kayıt siz açtıktan sonra başka biri tarafından değiştirildi. Sayfayı yenileyip tekrar deneyin.');
        }

        return $locked;
    }

    /**
     * Kilitli kayıtta geçişi uygular. Onay kaydı gibi işlemler kendi transaction'ları içinden çağırır.
     *
     * @param  array<string, mixed>  $data
     */
    public function applyLocked(ServiceOrder $locked, ServiceStatus $to, Employee $actor, array $data = []): void
    {
        $from = $locked->status;

        if (! $from->canMoveTo($to)) {
            throw new BusinessRuleViolation("\"{$from->label()}\" durumundaki servis \"{$to->label()}\" durumuna geçemez.");
        }

        $now = now();
        $note = isset($data['note']) && trim((string) $data['note']) !== '' ? mb_substr(trim((string) $data['note']), 0, 500) : null;

        match ($to) {
            ServiceStatus::Cancelled => $this->cancel($locked, $actor, $data),
            ServiceStatus::Ready => $this->ready($locked, $actor, $data),
            ServiceStatus::Delivered => $this->deliver($locked, $actor, $data),
            ServiceStatus::InProgress => $from === ServiceStatus::Ready ? $this->reopen($locked, $actor, $data) : $this->start($locked, $from, $actor),
            ServiceStatus::AwaitingApproval => $this->awaitApproval($locked),
            default => null,
        };

        $locked->status = $to;
        $locked->lock_version = $locked->lock_version + 1;
        $locked->updated_by = $actor->id;
        $locked->save();

        ServiceOrderStatusHistory::query()->create([
            'service_order_id' => $locked->id,
            'from_status' => $from,
            'to_status' => $to,
            'note' => match (true) {
                $to === ServiceStatus::Cancelled => $locked->cancel_reason,
                $from === ServiceStatus::Ready && $to === ServiceStatus::InProgress => mb_substr('Geri alındı: '.trim((string) ($data['reason'] ?? '')), 0, 500),
                default => $note,
            },
            'employee_id' => $actor->id,
            'created_at' => $now,
        ]);

        $this->activity->log('service.status_changed', $locked, ['status' => $from->value], ['status' => $to->value], $actor);

        ServiceStatusChanged::dispatch($locked->id, $from, $to);
    }

    /**
     * Servis iptalinde stoktan düşmüş parça satırları iptal edilir ve parçalar çıkış maliyetiyle depoya iade
     * edilir (Aşama 7). İşçilik ve dış hizmet satırları geçmiş için olduğu gibi kalır. Kapanmış servisin borcu ters
     * kayıtla silinir; alınmış kapora müşterinin alacağı olarak durur (Aşama 8).
     *
     * @param  array<string, mixed>  $data
     */
    private function cancel(ServiceOrder $locked, Employee $actor, array $data): void
    {
        $reason = trim((string) ($data['reason'] ?? ''));

        if ($reason === '') {
            throw new BusinessRuleViolation('İptal gerekçesi yazın.', 'reason');
        }

        $partLines = ServiceOrderItem::query()
            ->where('service_order_id', $locked->id)
            ->where('status', LineStatus::Approved->value)
            ->whereNotNull('product_id')
            ->lockForUpdate()->pluck('id')->map(fn ($id) => (int) $id)->all();

        if ($partLines !== []) {
            $this->stock->returnLines($partLines, $actor, 'Servis iptali '.$locked->tracking_no);
            ServiceOrderItem::query()->whereIn('id', $partLines)
                ->update(['status' => LineStatus::Cancelled->value, 'updated_by' => $actor->id, 'updated_at' => now()]);
        }

        $this->pricing->refreshTotals($locked);
        $this->closing->reopen($locked, $actor, 'iptal, '.$reason);
        $locked->cancelled_at = now();
        $locked->cancel_reason = mb_substr($reason, 0, 255);
    }

    /** @param  array<string, mixed>  $data */
    private function ready(ServiceOrder $locked, Employee $actor, array $data): void
    {
        $this->closing->close($locked, $actor, $data);
        $locked->completed_at = now();
    }

    /**
     * Teslimden önce işleme geri alma: kapanıştaki borç geri alınır, satırlar yeniden değiştirilebilir.
     *
     * @param  array<string, mixed>  $data
     */
    private function reopen(ServiceOrder $locked, Employee $actor, array $data): void
    {
        $reason = trim((string) ($data['reason'] ?? ''));

        if ($reason === '') {
            throw new BusinessRuleViolation('Geri alma gerekçesi yazın.', 'reason');
        }

        $this->closing->reopen($locked, $actor, 'işleme geri alındı, '.$reason);
        $locked->completed_at = null;
    }

    /** @param  array<string, mixed>  $data */
    private function deliver(ServiceOrder $locked, Employee $actor, array $data): void
    {
        $name = trim((string) ($data['delivered_to_name'] ?? ''));
        $km = $data['delivery_km'] ?? null;

        if ($name === '') {
            throw new BusinessRuleViolation('Aracı teslim alan kişinin adını yazın.', 'delivered_to_name');
        }

        if (! is_numeric($km) || (int) $km < 0) {
            throw new BusinessRuleViolation('Teslim kilometresini yazın.', 'delivery_km');
        }

        $km = (int) $km;

        if ($locked->vehicle !== null && $locked->vehicle->current_km !== $km) {
            try {
                $this->vehicles->recordKm($locked->vehicle, $km, (bool) ($data['confirm_km_rollback'] ?? false), $actor, self::KM_SOURCE, $locked->id);
            } catch (BusinessRuleViolation $e) {
                throw new BusinessRuleViolation($e->getMessage(), 'delivery_km');
            }
        }

        $this->closing->settleDelivery($locked, $actor, $data);

        $locked->delivered_at = now();
        $locked->delivered_to_name = mb_substr($name, 0, 150);
        $locked->delivery_km = $km;
    }

    /**
     * Kabul, arıza tespit veya onaydan işleme geçişte taslak satırlar kesinleşir (müşteri onayı ya alındı
     * ya da danışman bu adımı atladı). Parça bekleme veya kalite kontrolden dönüşte değişmez.
     */
    private function start(ServiceOrder $locked, ServiceStatus $from, Employee $actor): void
    {
        if ($from === ServiceStatus::AwaitingApproval
            && ServiceApproval::query()->where('service_order_id', $locked->id)->where('status', ApprovalStatus::Pending->value)->exists()) {
            throw new BusinessRuleViolation('Önce bekleyen müşteri onayının yanıtını kaydedin.');
        }

        if (in_array($from, [ServiceStatus::Received, ServiceStatus::Diagnosing, ServiceStatus::AwaitingApproval], true)) {
            $this->approveDrafts($locked, $actor);
        }
    }

    private function awaitApproval(ServiceOrder $locked): void
    {
        if (! ServiceApproval::query()->where('service_order_id', $locked->id)->where('status', ApprovalStatus::Pending->value)->exists()) {
            throw new BusinessRuleViolation('Müşteri onayı istemek için "Onay iste" bölümünü kullanın.');
        }
    }

    /**
     * Taslak satırları onaylar. Ürüne bağlı parça satırları aynı transaction'da stoktan düşer ve çıkış
     * maliyeti satıra yazılır; eksi stok izni kapalıyken eksik parça varsa hiçbir satır onaylanmaz.
     */
    public function approveDrafts(ServiceOrder $locked, Employee $actor): int
    {
        $drafts = ServiceOrderItem::query()
            ->where('service_order_id', $locked->id)
            ->where('status', LineStatus::Draft->value)
            ->orderBy('id')->lockForUpdate()->get();

        if ($drafts->isEmpty()) {
            return 0;
        }

        $parts = $drafts->filter(fn (ServiceOrderItem $line) => $line->product_id !== null)
            ->map(fn (ServiceOrderItem $line) => [
                'id' => (int) $line->id,
                'product_id' => (int) $line->product_id,
                'warehouse_id' => $line->warehouse_id === null ? null : (int) $line->warehouse_id,
                'quantity' => (string) $line->getRawOriginal('quantity'),
            ])->values()->all();

        $costs = $this->stock->issue($parts, $actor);
        $now = now();

        foreach ($costs as $lineId => $cost) {
            ServiceOrderItem::query()->whereKey($lineId)->update(['unit_cost' => $cost]);
        }

        return ServiceOrderItem::query()
            ->whereIn('id', $drafts->pluck('id'))
            ->update(['status' => LineStatus::Approved->value, 'confirmed_at' => $now, 'confirmed_by' => $actor->id, 'updated_by' => $actor->id, 'updated_at' => $now]);
    }
}
