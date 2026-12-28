<?php

namespace App\Modules\Service\Support;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Models\ServiceOrderStatusHistory;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Durumu değiştirmeden yapılan mali işlemler: fiyatlandırma öncesinden "Teslime hazır" bekleyen servisin kapatılması
 * ve teslim sonrası revizyon (servis.revize). Revizyon sürerken eski borç ve tahsilatlar yerinde kalır.
 */
class ServiceRevisions
{
    public function __construct(
        private readonly ServiceStateMachine $machine,
        private readonly ServiceClosing $closing,
        private readonly ActivityLogger $activity,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function closeWaiting(ServiceOrder $order, array $data, Employee $actor, int $version): void
    {
        if (! ServicePermissions::mayEnter($actor, ServiceStatus::Ready)) {
            throw new BusinessRuleViolation('Servis kapatma yetkiniz yok.');
        }

        $this->run($order, $version, function (ServiceOrder $locked) use ($data, $actor): void {
            if ($locked->status !== ServiceStatus::Ready || $locked->closed_at !== null) {
                throw new BusinessRuleViolation('Bu servis zaten kapatılmış veya henüz teslime hazır değil.');
            }

            $this->closing->close($locked, $actor, $data);
            $this->save($locked, $actor, 'Servis kapatıldı', 'service.closed');
        });
    }

    public function start(ServiceOrder $order, string $reason, Employee $actor, int $version): void
    {
        $this->assertMayRevise($actor);
        $reason = trim($reason);

        if ($reason === '') {
            throw new BusinessRuleViolation('Revizyon gerekçesi yazın.', 'reason');
        }

        $this->run($order, $version, function (ServiceOrder $locked) use ($reason, $actor): void {
            if ($locked->status !== ServiceStatus::Delivered || $locked->closed_at === null || ! $locked->is_locked) {
                throw new BusinessRuleViolation('Yalnız teslim edilmiş ve kapanmış servis revize edilebilir.');
            }

            $locked->forceFill(['is_locked' => false, 'revision_no' => $locked->revision_no + 1]);
            $this->save($locked, $actor, "Revizyon {$locked->revision_no} başladı: {$reason}", 'service.revision_started');
        });
    }

    /** @param  array<string, mixed>  $data */
    public function complete(ServiceOrder $order, array $data, Employee $actor, int $version): void
    {
        $this->assertMayRevise($actor);

        $this->run($order, $version, function (ServiceOrder $locked) use ($data, $actor): void {
            if (! $locked->isUnderRevision()) {
                throw new BusinessRuleViolation('Serviste açık revizyon yok.');
            }

            // Revizyonda eklenen satırlar kesinleşir; parçalar bu anda stoktan düşer.
            $this->machine->approveDrafts($locked, $actor);
            $this->closing->completeRevision($locked, $actor, $data);
            $this->save($locked, $actor, "Revizyon {$locked->revision_no} tamamlandı", 'service.revision_completed');
        });
    }

    private function assertMayRevise(Employee $actor): void
    {
        if (! ServicePermissions::revises($actor)) {
            throw new BusinessRuleViolation('Kapalı servisi revize etme yetkiniz yok.');
        }
    }

    /** @param  \Closure(ServiceOrder): void  $action */
    private function run(ServiceOrder $order, int $version, \Closure $action): void
    {
        DB::connection(TenantContext::CONNECTION)->transaction(fn () => $action($this->machine->lock($order, $version)));
    }

    private function save(ServiceOrder $locked, Employee $actor, string $note, string $event): void
    {
        $locked->forceFill(['lock_version' => $locked->lock_version + 1, 'updated_by' => $actor->id])->save();

        ServiceOrderStatusHistory::query()->create([
            'service_order_id' => $locked->id,
            'from_status' => $locked->status,
            'to_status' => $locked->status,
            'note' => mb_substr($note, 0, 500),
            'employee_id' => $actor->id,
            'created_at' => now(),
        ]);

        $this->activity->log($event, $locked, null, ['note' => mb_substr($note, 0, 255), 'revision_no' => $locked->revision_no, 'grand_total' => (string) $locked->grand_total], $actor);
    }
}
