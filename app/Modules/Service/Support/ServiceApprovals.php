<?php

namespace App\Modules\Service\Support;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\Decimal;
use App\Modules\Core\Support\Money;
use App\Modules\Service\Enums\ApprovalChannel;
use App\Modules\Service\Enums\ApprovalStatus;
use App\Modules\Service\Enums\LineStatus;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Service\Models\ServiceApproval;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Models\ServiceOrderItem;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Müşteri onayı: danışman onay ister (servis "Müşteri onayı bekleniyor"a geçer), yanıtı kaydeder.
 * Onaylanırsa taslak satırlar kesinleşir ve servis işleme geçer.
 * Tutar, taslak satırların KDV dahil toplamıdır; yanıt kaydedilmeden değişirse danışman yeni tutarı teyit ettiğini işaretler.
 */
class ServiceApprovals
{
    public function __construct(
        private readonly ServiceStateMachine $machine,
        private readonly ActivityLogger $activity,
        private readonly ServicePricing $pricing,
    ) {}

    public function request(ServiceOrder $order, string $description, ApprovalChannel $channel, Employee $actor, ?int $expectedVersion): ServiceApproval
    {
        $this->assertManager($actor);

        return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($order, $description, $channel, $actor, $expectedVersion): ServiceApproval {
            $locked = $this->machine->lock($order, $expectedVersion);

            if (! $locked->status->canMoveTo(ServiceStatus::AwaitingApproval)) {
                throw new BusinessRuleViolation("\"{$locked->status->label()}\" durumundaki serviste onay istenemez.");
            }

            if (! ServiceOrderItem::query()->where('service_order_id', $locked->id)->where('status', LineStatus::Draft->value)->exists()) {
                throw new BusinessRuleViolation('Onaylatılacak taslak satır yok. Önce yapılacak işleri ve parçaları ekleyin.');
            }

            $approval = ServiceApproval::query()->create([
                'service_order_id' => $locked->id,
                'description' => mb_substr(trim($description), 0, 500),
                'amount' => $this->pricing->draftTotal($locked),
                'channel' => $channel,
                'status' => ApprovalStatus::Pending,
                'requested_at' => now(),
                'recorded_by' => $actor->id,
            ]);

            $this->machine->applyLocked($locked, ServiceStatus::AwaitingApproval, $actor, ['note' => 'Onay istendi: '.$channel->label()]);
            $this->activity->log('service.approval_requested', $locked, null, ['approval_id' => $approval->id, 'channel' => $channel->value, 'amount' => (string) $approval->amount], $actor);
            $order->setRawAttributes($locked->getAttributes(), true);

            return $approval;
        });
    }

    public function respond(ServiceApproval $approval, bool $approved, ?string $note, Employee $actor, bool $confirmAmount = false): void
    {
        $this->assertManager($actor);

        // İçeride ilk sorgu servis kilididir; sonraki okumalar (taslak toplamı) böylece güncel veriyi görür.
        $order = ServiceOrder::query()->findOrFail($approval->service_order_id);

        DB::connection(TenantContext::CONNECTION)->transaction(function () use ($approval, $approved, $note, $actor, $confirmAmount, $order): void {
            $locked = $this->machine->lock($order);
            $record = ServiceApproval::query()->lockForUpdate()->findOrFail($approval->id);

            if ($record->status !== ApprovalStatus::Pending) {
                throw new BusinessRuleViolation('Bu onay talebinin yanıtı zaten kaydedilmiş.');
            }

            $amount = $approved ? $this->pricing->draftTotal($locked) : (string) $record->amount;
            $oldAmount = (string) $record->amount;

            if (Decimal::cmp($amount, $oldAmount) !== 0 && ! $confirmAmount) {
                throw new BusinessRuleViolation('Tutar onay istendikten sonra '.Money::format($oldAmount).' yerine '.Money::format($amount).' oldu. Yeni tutarı müşteriyle teyit edip işaretleyin.', 'confirm_amount');
            }

            $record->forceFill([
                'amount' => $amount,
                'status' => $approved ? ApprovalStatus::Approved : ApprovalStatus::Rejected,
                'responded_at' => now(),
                'note' => $note === null || trim($note) === '' ? null : mb_substr(trim($note), 0, 500),
            ])->save();

            $this->activity->log($approved ? 'service.approval_approved' : 'service.approval_rejected', $locked, ['amount' => $oldAmount], ['approval_id' => $record->id, 'amount' => $amount], $actor);

            if ($approved) {
                $this->machine->approveDrafts($locked, $actor);

                if ($locked->status === ServiceStatus::AwaitingApproval) {
                    $this->machine->applyLocked($locked, ServiceStatus::InProgress, $actor, ['note' => 'Müşteri onayladı']);
                }
            }
        });
    }

    private function assertManager(Employee $actor): void
    {
        if (! ServicePermissions::manages($actor)) {
            throw new BusinessRuleViolation('Müşteri onayı işlemleri için yetkiniz yok.');
        }
    }
}
