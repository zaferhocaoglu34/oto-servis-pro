<?php

namespace App\Modules\Appointment\Support;

use App\Modules\Appointment\Enums\AppointmentStatus;
use App\Modules\Appointment\Models\Appointment;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vehicle\Models\Vehicle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Randevular. Aynı saate birden çok randevu verilebilir (plan, 8. karar: kapasite sınırı yok).
 * Servise dönüştürme ServiceIntake içinde, servis kaydıyla aynı transaction'da yapılır.
 */
class AppointmentService
{
    public const DEFAULT_MINUTES = 60;

    public function __construct(private readonly ActivityLogger $activity) {}

    /**
     * @param  array<string, mixed>  $data  vehicle_id | (contact_name, contact_phone), starts_at (yerel), duration_minutes, requested_work, assigned_employee_id
     */
    public function create(array $data, Branch $branch, Employee $actor): Appointment
    {
        $appointment = new Appointment;
        $appointment->branch_id = $branch->id;
        $appointment->status = AppointmentStatus::Scheduled;
        $appointment->created_by = $actor->id;
        $this->fill($appointment, $data, $actor);
        $appointment->save();

        $this->activity->log('appointment.created', $appointment, null, ['starts_at' => $appointment->starts_at->toIso8601String(), 'vehicle_id' => $appointment->vehicle_id], $actor);

        return $appointment;
    }

    /** @param  array<string, mixed>  $data */
    public function update(Appointment $appointment, array $data, Employee $actor): void
    {
        DB::connection(TenantContext::CONNECTION)->transaction(function () use ($appointment, $data, $actor): void {
            $locked = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            $this->assertScheduled($locked);
            $this->fill($locked, $data, $actor);
            $changed = array_keys($locked->getDirty());
            $locked->save();
            $this->activity->log('appointment.updated', $locked, null, ['fields' => $changed], $actor);
        });
    }

    public function setStatus(Appointment $appointment, AppointmentStatus $status, Employee $actor): void
    {
        if (! in_array($status, [AppointmentStatus::Cancelled, AppointmentStatus::NoShow], true)) {
            throw new BusinessRuleViolation('Randevu bu duruma elle alınamaz.');
        }

        DB::connection(TenantContext::CONNECTION)->transaction(function () use ($appointment, $status, $actor): void {
            $locked = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            $this->assertScheduled($locked);
            $locked->forceFill(['status' => $status, 'updated_by' => $actor->id])->save();
            $this->activity->log('appointment.'.$status->value, $locked, null, null, $actor);
        });
    }

    /** @param  array<string, mixed>  $data */
    private function fill(Appointment $appointment, array $data, Employee $actor): void
    {
        $vehicle = isset($data['vehicle_id']) ? Vehicle::query()->findOrFail((int) $data['vehicle_id']) : null;

        if ($vehicle === null && trim((string) ($data['contact_name'] ?? '')) === '') {
            throw new BusinessRuleViolation('Kayıtlı bir araç seçin veya iletişim adını yazın.', 'contact_name');
        }

        $starts = Carbon::parse((string) $data['starts_at'], 'Europe/Istanbul')->utc();
        $minutes = (int) ($data['duration_minutes'] ?? self::DEFAULT_MINUTES);

        $appointment->vehicle_id = $vehicle?->id;
        $appointment->customer_id = $vehicle?->customer_id;
        $appointment->contact_name = $vehicle === null ? trim((string) $data['contact_name']) : null;
        $appointment->contact_phone = $vehicle === null ? ($data['contact_phone'] ?? null) : null;
        $appointment->starts_at = $starts;
        $appointment->ends_at = $starts->copy()->addMinutes($minutes);
        $appointment->requested_work = $data['requested_work'] ?? null;
        $appointment->assigned_employee_id = $data['assigned_employee_id'] ?? null;
        $appointment->updated_by = $actor->id;
    }

    private function assertScheduled(Appointment $appointment): void
    {
        if ($appointment->status !== AppointmentStatus::Scheduled) {
            throw new BusinessRuleViolation('Servise dönüşmüş, iptal edilmiş veya gelmedi olarak işaretlenmiş randevu değiştirilemez.');
        }
    }
}
