<?php

namespace App\Modules\Service\Support;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Models\ServiceTrackingLink;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Müşteri takip bağlantısının yaşam döngüsü (Aşama 9). Bağlantı servis açıkken geçerlidir; teslim veya iptalden
 * EXPIRES_AFTER_DAYS gün sonra kendiliğinden kapanır. Kapatılan bağlantı ancak yeni kodla yeniden açılır.
 * Kod işlem günlüğüne yazılmaz.
 */
class ServiceTracking
{
    public const TOKEN_LENGTH = 40;

    public const EXPIRES_AFTER_DAYS = 30;

    public function __construct(private readonly ActivityLogger $activity) {}

    /** Serviste bağlantı yoksa oluşturur, varsa olanı döner. Servis satırı kilitlendiği için eşzamanlı istekler tek kayıt üretir. */
    public function ensure(ServiceOrder $order, Employee $actor): ServiceTrackingLink
    {
        return $this->locked($order, function (ServiceOrder $locked, ?ServiceTrackingLink $link) use ($actor): ServiceTrackingLink {
            if ($link !== null) {
                return $link;
            }

            $this->assertMayOpen($locked);

            return $this->issue($locked, null, $actor, 'service.tracking_created');
        });
    }

    /** Yeni kod üretir; eski bağlantı o anda geçersiz olur, kapatılmış bağlantı yeniden açılır. */
    public function renew(ServiceOrder $order, Employee $actor): ServiceTrackingLink
    {
        return $this->locked($order, function (ServiceOrder $locked, ?ServiceTrackingLink $link) use ($actor): ServiceTrackingLink {
            $this->assertMayOpen($locked);

            return $this->issue($locked, $link, $actor, 'service.tracking_renewed');
        });
    }

    public function revoke(ServiceOrder $order, Employee $actor): void
    {
        $this->locked($order, function (ServiceOrder $locked, ?ServiceTrackingLink $link) use ($actor): void {
            if ($link === null || $link->revoked_at !== null) {
                return;
            }

            $link->forceFill(['revoked_at' => now(), 'updated_by' => $actor->id])->save();
            $this->activity->log('service.tracking_revoked', $locked, null, null, $actor);
        });
    }

    /** KVKK anonimleştirmesi: müşterinin bütün servislerindeki bağlantılar kapanır. */
    public function revokeForCustomer(int $customerId, ?Employee $actor): int
    {
        return ServiceTrackingLink::query()
            ->whereIn('service_order_id', ServiceOrder::query()->where('customer_id', $customerId)->select('id'))
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_by' => $actor?->id, 'updated_at' => now()]);
    }

    /** Koda karşılık gelen geçerli bağlantının servisi; yanlış, kapatılmış ve süresi dolmuş kod ayırt edilmeden null döner. */
    public function resolve(string $token): ?ServiceOrder
    {
        if (preg_match('/^[A-Za-z0-9]{'.self::TOKEN_LENGTH.'}$/D', $token) !== 1) {
            return null;
        }

        $link = ServiceTrackingLink::query()->with('order')->where('token_hash', self::hash($token))->whereNull('revoked_at')->first();

        return $link?->order === null || self::isExpired($link->order) ? null : $link->order;
    }

    public function url(ServiceTrackingLink $link): string
    {
        return route('tracking.show', ['token' => $link->token]);
    }

    /** Teslim veya iptalden sonra bağlantının kapanacağı an; açık serviste null. */
    public static function expiresAt(ServiceOrder $order): ?Carbon
    {
        $closedAt = match ($order->status) {
            ServiceStatus::Delivered => $order->delivered_at,
            ServiceStatus::Cancelled => $order->cancelled_at,
            default => null,
        };

        return $closedAt === null ? null : Carbon::parse($closedAt)->addDays(self::EXPIRES_AFTER_DAYS);
    }

    public static function isExpired(ServiceOrder $order): bool
    {
        return self::expiresAt($order)?->lessThanOrEqualTo(now()) ?? false;
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private function issue(ServiceOrder $order, ?ServiceTrackingLink $link, Employee $actor, string $event): ServiceTrackingLink
    {
        $token = Str::random(self::TOKEN_LENGTH);
        $link ??= new ServiceTrackingLink(['service_order_id' => $order->id, 'created_by' => $actor->id]);
        $link->forceFill(['token' => $token, 'token_hash' => self::hash($token), 'revoked_at' => null, 'updated_by' => $actor->id])->save();
        $this->activity->log($event, $order, null, null, $actor);

        return $link;
    }

    private function assertMayOpen(ServiceOrder $order): void
    {
        if (self::isExpired($order)) {
            throw new BusinessRuleViolation('Servis kapanalı '.self::EXPIRES_AFTER_DAYS.' günden fazla oldu; takip bağlantısı artık açılamaz.', 'tracking');
        }

        if ($order->customer === null || $order->customer->isAnonymized()) {
            throw new BusinessRuleViolation('Anonimleştirilmiş müşterinin servisinde takip bağlantısı açılamaz.', 'tracking');
        }
    }

    /**
     * @template T
     *
     * @param  \Closure(ServiceOrder, ServiceTrackingLink|null): T  $callback
     * @return T
     */
    private function locked(ServiceOrder $order, \Closure $callback): mixed
    {
        return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($order, $callback): mixed {
            $locked = ServiceOrder::query()->lockForUpdate()->findOrFail($order->id);

            return $callback($locked, ServiceTrackingLink::query()->where('service_order_id', $locked->id)->lockForUpdate()->first());
        });
    }
}
