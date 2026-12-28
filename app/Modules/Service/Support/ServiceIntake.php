<?php

namespace App\Modules\Service\Support;

use App\Modules\Appointment\Enums\AppointmentStatus;
use App\Modules\Appointment\Models\Appointment;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\DocumentNumbers;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Support\CustomerService;
use App\Modules\Service\Enums\ServicePriority;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Service\Events\ServiceStatusChanged;
use App\Modules\Service\Models\ServiceInspection;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Models\ServiceOrderStatusHistory;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vehicle\Models\Vehicle;
use App\Modules\Vehicle\Support\VehicleService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Servis kabulü ve servis bilgilerinin düzenlenmesi. Kabulde servis, kontrol listesi, km kaydı,
 * (gerekirse) yeni müşteri/araç, randevu bağlantısı ve müşteri takip bağlantısı tek transaction'da yazılır.
 */
class ServiceIntake
{
    /** Araç krokisindeki bölgeler (plan, 5. karar). */
    public const DAMAGE_ZONES = [
        'front_bumper' => 'Ön tampon',
        'hood' => 'Kaput',
        'roof' => 'Tavan',
        'trunk' => 'Bagaj kapağı',
        'rear_bumper' => 'Arka tampon',
        'windshield' => 'Ön cam',
        'left_front_fender' => 'Sol ön çamurluk',
        'left_front_door' => 'Sol ön kapı',
        'left_rear_door' => 'Sol arka kapı',
        'left_rear_fender' => 'Sol arka çamurluk',
        'right_front_fender' => 'Sağ ön çamurluk',
        'right_front_door' => 'Sağ ön kapı',
        'right_rear_door' => 'Sağ arka kapı',
        'right_rear_fender' => 'Sağ arka çamurluk',
    ];

    public const DAMAGE_TYPES = [
        'scratch' => 'Çizik',
        'dent' => 'Göçük',
        'broken' => 'Kırık',
        'paint' => 'Boya farkı',
    ];

    public function __construct(
        private readonly DocumentNumbers $numbers,
        private readonly CustomerService $customers,
        private readonly VehicleService $vehicles,
        private readonly ActivityLogger $activity,
        private readonly ServiceTracking $tracking,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Doğrulanmış kabul formu: vehicle_id veya (customer_id|new_customer + new_vehicle),
     *                                      intake_km, complaint, priority, advisor_id, promised_at, fuel_level, damage_marks,
     *                                      items_left, appointment_id, confirm_open_service, confirm_km_rollback.
     */
    public function open(array $data, Branch $branch, Employee $actor): ServiceOrder
    {
        $vehicleId = isset($data['vehicle_id']) ? (int) $data['vehicle_id'] : null;

        if ($vehicleId !== null && ! ($data['confirm_open_service'] ?? false)) {
            $this->assertNoOpenService($vehicleId);
        }

        // Sayaç satırları iş transaction'ından önce hazırlanır (yıllık takip no ve hızlı müşteri numaraları).
        $this->numbers->prepare('service_order');

        if (isset($data['new_customer'])) {
            $this->customers->prepareNumbers();
        }

        return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($data, $branch, $actor, $vehicleId): ServiceOrder {
            $vehicle = $vehicleId !== null
                ? Vehicle::query()->findOrFail($vehicleId)
                : $this->registerVehicle($data, $actor);

            $appointment = isset($data['appointment_id'])
                ? Appointment::query()->lockForUpdate()->findOrFail((int) $data['appointment_id'])
                : null;

            if ($appointment !== null && $appointment->status !== AppointmentStatus::Scheduled) {
                throw new BusinessRuleViolation('Bu randevu zaten servise dönüştürülmüş veya iptal edilmiş.', 'appointment_id');
            }

            $order = new ServiceOrder;
            $order->forceFill([
                'uuid' => (string) Str::uuid7(),
                'tracking_no' => $this->numbers->next('service_order'),
                'branch_id' => $branch->id,
                'customer_id' => $vehicle->customer_id,
                'vehicle_id' => $vehicle->id,
                'appointment_id' => $appointment?->id,
                'advisor_id' => $data['advisor_id'] ?? $actor->id,
                'status' => ServiceStatus::Received,
                'priority' => $data['priority'] ?? ServicePriority::Normal,
                'intake_km' => $data['intake_km'] ?? null,
                'complaint' => (string) $data['complaint'],
                'promised_at' => $this->utc($data['promised_at'] ?? null),
                'received_at' => now(),
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ])->save();

            if (isset($data['intake_km']) && (int) $data['intake_km'] !== $vehicle->current_km) {
                try {
                    $this->vehicles->recordKm($vehicle, (int) $data['intake_km'], (bool) ($data['confirm_km_rollback'] ?? false), $actor, ServiceStateMachine::KM_SOURCE, $order->id);
                } catch (BusinessRuleViolation $e) {
                    throw new BusinessRuleViolation($e->getMessage(), 'intake_km');
                }
            }

            ServiceInspection::query()->create([
                'service_order_id' => $order->id,
                'fuel_level' => $data['fuel_level'] ?? null,
                'damage_marks' => $this->damageMarks($data['damage_marks'] ?? []),
                'items_left' => $data['items_left'] ?? null,
                'inspected_by' => $actor->id,
            ]);

            ServiceOrderStatusHistory::query()->create([
                'service_order_id' => $order->id,
                'from_status' => null,
                'to_status' => ServiceStatus::Received,
                'employee_id' => $actor->id,
                'created_at' => now(),
            ]);

            if ($appointment !== null) {
                $appointment->forceFill(['status' => AppointmentStatus::Converted, 'service_order_id' => $order->id, 'updated_by' => $actor->id])->save();
            }

            $this->activity->log('service.opened', $order, null, [
                'tracking_no' => $order->tracking_no,
                'vehicle_id' => $vehicle->id,
                'customer_id' => $vehicle->customer_id,
                'appointment_id' => $appointment?->id,
            ], $actor);

            $this->tracking->ensure($order, $actor);

            ServiceStatusChanged::dispatch($order->id, null, ServiceStatus::Received);

            return $order;
        });
    }

    /**
     * Servis bilgilerini günceller (şikayet, tespit, iç not, öncelik, danışman, tahmini teslim).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(ServiceOrder $order, array $data, Employee $actor, ServiceStateMachine $machine, ?int $expectedVersion): ServiceOrder
    {
        return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($order, $data, $actor, $machine, $expectedVersion): ServiceOrder {
            $locked = $machine->lock($order, $expectedVersion);

            if ($locked->status->isClosed()) {
                throw new BusinessRuleViolation('Teslim edilmiş veya iptal edilmiş servis düzenlenemez.');
            }

            $fields = ['complaint', 'diagnosis', 'internal_note', 'priority', 'advisor_id', 'promised_at'];
            $old = $locked->only($fields);

            $locked->forceFill([
                'complaint' => (string) $data['complaint'],
                'diagnosis' => $data['diagnosis'] ?? null,
                'internal_note' => $data['internal_note'] ?? null,
                'priority' => $data['priority'] ?? ServicePriority::Normal,
                'advisor_id' => $data['advisor_id'] ?? $locked->advisor_id,
                'promised_at' => $this->utc($data['promised_at'] ?? null),
                'lock_version' => $locked->lock_version + 1,
                'updated_by' => $actor->id,
            ])->save();

            $changed = array_keys(array_diff_assoc(
                array_map(fn ($v) => (string) ($v instanceof \BackedEnum ? $v->value : $v), $old),
                array_map(fn ($v) => (string) ($v instanceof \BackedEnum ? $v->value : $v), $locked->only($fields)),
            ));

            if ($changed !== []) {
                $this->activity->log('service.updated', $locked, null, ['fields' => $changed], $actor);
            }

            $order->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }

    /** Teknisyenin arıza tespiti notu (servis.atanan da yazabilir). */
    public function recordDiagnosis(ServiceOrder $order, string $diagnosis, Employee $actor, ServiceStateMachine $machine): void
    {
        DB::connection(TenantContext::CONNECTION)->transaction(function () use ($order, $diagnosis, $actor, $machine): void {
            $locked = $machine->lock($order);

            if ($locked->status->isClosed()) {
                throw new BusinessRuleViolation('Teslim edilmiş veya iptal edilmiş servis düzenlenemez.');
            }

            $locked->forceFill(['diagnosis' => $diagnosis, 'updated_by' => $actor->id])->save();
            $this->activity->log('service.diagnosis_recorded', $locked, null, ['length' => mb_strlen($diagnosis)], $actor);
        });
    }

    /** Aracın açık (teslim edilmemiş, iptal edilmemiş) servisi varsa onay ister (plan, 3. karar). */
    public function assertNoOpenService(int $vehicleId): void
    {
        $open = ServiceOrder::query()
            ->where('vehicle_id', $vehicleId)
            ->whereIn('status', array_map(fn (ServiceStatus $s) => $s->value, ServiceStatus::open()))
            ->orderBy('id')
            ->pluck('tracking_no');

        if ($open->isNotEmpty()) {
            throw new BusinessRuleViolation(
                'Bu araç için açık servis var ('.$open->join(', ').'). Ayrı bir iş için yine de açmak istiyorsanız onay kutusunu işaretleyin.',
                'confirm_open_service',
            );
        }
    }

    /** @param  array<string, mixed>  $data */
    private function registerVehicle(array $data, Employee $actor): Vehicle
    {
        $owner = isset($data['customer_id'])
            ? Customer::query()->findOrFail((int) $data['customer_id'])
            : $this->customers->create((array) $data['new_customer'], $actor);

        return $this->vehicles->create($owner, (array) $data['new_vehicle'], $actor);
    }

    /**
     * @param  mixed  $marks  [{zone, type}, ...]
     * @return list<array{zone: string, type: string}>
     */
    private function damageMarks(mixed $marks): array
    {
        $result = [];

        foreach (is_array($marks) ? $marks : [] as $mark) {
            $zone = is_array($mark) ? (string) ($mark['zone'] ?? '') : '';
            $type = is_array($mark) ? (string) ($mark['type'] ?? '') : '';

            if (isset(self::DAMAGE_ZONES[$zone], self::DAMAGE_TYPES[$type])) {
                $result[$zone.'|'.$type] = ['zone' => $zone, 'type' => $type];
            }
        }

        return array_values($result);
    }

    /** Formdaki yerel saat (Europe/Istanbul) UTC'ye çevrilir. */
    private function utc(mixed $local): ?Carbon
    {
        if ($local === null || $local === '') {
            return null;
        }

        return Carbon::parse((string) $local, 'Europe/Istanbul')->utc();
    }
}
