<?php

namespace App\Modules\Vehicle\Support;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Customer\Models\Customer;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vehicle\Models\Vehicle;
use App\Modules\Vehicle\Models\VehicleKmLog;
use App\Modules\Vehicle\Models\VehicleOwnership;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Araç kartının tek giriş kapısı: kayıt, düzenleme, kilometre, sahiplik devri ve silme.
 * Mükerrer plaka veritabanındaki benzersiz indeksle engellenir; paralel kayıtta da yalnız biri yazılır.
 */
class VehicleService
{
    public const KM_SOURCE_MANUAL = 'manual';

    private const FIELDS = ['brand_id', 'model_year', 'vin', 'engine_no', 'fuel_type', 'transmission', 'color', 'notes'];

    public function __construct(
        private readonly VehicleCatalog $catalog,
        private readonly ActivityLogger $activity,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Doğrulanmış veri; plaka normalize edilmiş, model_name serbest metin.
     */
    public function create(Customer $owner, array $data, ?Employee $actor = null): Vehicle
    {
        $this->assertPlateFree((string) $data['plate']);

        try {
            return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($owner, $data, $actor): Vehicle {
                $vehicle = new Vehicle;
                $vehicle->uuid = (string) Str::uuid7();
                $vehicle->plate = (string) $data['plate'];
                $vehicle->customer_id = $owner->id;
                $vehicle->created_by = $actor?->id;
                $this->fill($vehicle, $data, $actor);
                $vehicle->save();

                VehicleOwnership::query()->create([
                    'vehicle_id' => $vehicle->id,
                    'customer_id' => $owner->id,
                    'started_at' => now(),
                    'note' => 'İlk kayıt',
                    'created_by' => $actor?->id,
                ]);

                if (isset($data['current_km'])) {
                    $this->writeKm($vehicle, (int) $data['current_km'], false, $actor);
                }

                $this->activity->log('vehicle.created', $vehicle, null, $this->snapshot($vehicle), $actor);

                return $vehicle;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Kontrol ile kayıt arasında başka bir kullanıcı aynı plakayı kaydetti.
            $this->assertPlateFree((string) $data['plate']);

            throw $e;
        }
    }

    /** @param  array<string, mixed>  $data */
    public function update(Vehicle $vehicle, array $data, ?Employee $actor = null, bool $confirmKmRollback = false): Vehicle
    {
        $plate = (string) $data['plate'];

        if ($plate !== $vehicle->plate) {
            $this->assertPlateFree($plate, $vehicle->id);
        }

        try {
            return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($vehicle, $data, $actor, $plate, $confirmKmRollback): Vehicle {
                $locked = Vehicle::query()->lockForUpdate()->findOrFail($vehicle->id);
                $old = $this->snapshot($locked);

                $locked->plate = $plate;
                $this->fill($locked, $data, $actor);
                $locked->save();

                if (isset($data['current_km']) && (int) $data['current_km'] !== $locked->current_km) {
                    $this->recordKmLocked($locked, (int) $data['current_km'], $confirmKmRollback, $actor);
                }

                $new = $this->snapshot($locked->refresh());
                $changedOld = array_diff_assoc(array_map('strval', $old), array_map('strval', $new));

                if ($changedOld !== []) {
                    $this->activity->log('vehicle.updated', $locked, array_intersect_key($old, $changedOld), array_intersect_key($new, $changedOld), $actor);
                }

                return $locked;
            });
        } catch (UniqueConstraintViolationException $e) {
            $this->assertPlateFree($plate, $vehicle->id);

            throw $e;
        }
    }

    /**
     * Kilometre kaydı. Son kayıttan düşükse onay gerekir ve kayıt "geri km uyarısı" ile işaretlenir.
     */
    public function recordKm(Vehicle $vehicle, int $km, bool $confirmRollback = false, ?Employee $actor = null, ?string $sourceType = null, ?int $sourceId = null): void
    {
        DB::connection(TenantContext::CONNECTION)->transaction(function () use ($vehicle, $km, $confirmRollback, $actor, $sourceType, $sourceId): void {
            $locked = Vehicle::query()->lockForUpdate()->findOrFail($vehicle->id);
            $this->recordKmLocked($locked, $km, $confirmRollback, $actor, $sourceType, $sourceId);
            $vehicle->setRawAttributes($locked->getAttributes(), true);
        });
    }

    public function transfer(Vehicle $vehicle, Customer $newOwner, ?string $note = null, ?Employee $actor = null): void
    {
        DB::connection(TenantContext::CONNECTION)->transaction(function () use ($vehicle, $newOwner, $note, $actor): void {
            $locked = Vehicle::query()->lockForUpdate()->findOrFail($vehicle->id);

            if ($locked->customer_id === $newOwner->id) {
                throw new BusinessRuleViolation('Araç zaten bu müşteriye kayıtlı.', 'customer_id');
            }

            if ($newOwner->trashed()) {
                throw new BusinessRuleViolation('Silinmiş müşteriye araç devredilemez.', 'customer_id');
            }

            $now = now();
            $previousOwner = $locked->customer_id;

            VehicleOwnership::query()->where('vehicle_id', $locked->id)->whereNull('ended_at')->update(['ended_at' => $now]);
            VehicleOwnership::query()->create([
                'vehicle_id' => $locked->id,
                'customer_id' => $newOwner->id,
                'started_at' => $now,
                'note' => $note === null || trim($note) === '' ? null : mb_substr(trim($note), 0, 255),
                'created_by' => $actor?->id,
            ]);

            $locked->forceFill(['customer_id' => $newOwner->id, 'updated_by' => $actor?->id])->save();
            $vehicle->setRawAttributes($locked->getAttributes(), true);

            $this->activity->log('vehicle.transferred', $locked, ['customer_id' => $previousOwner], ['customer_id' => $newOwner->id], $actor);
        });
    }

    public function delete(Vehicle $vehicle, ?Employee $actor = null): void
    {
        DB::connection(TenantContext::CONNECTION)->transaction(function () use ($vehicle, $actor): void {
            $locked = Vehicle::query()->lockForUpdate()->findOrFail($vehicle->id);
            $locked->forceFill(['updated_by' => $actor?->id])->save();
            $locked->delete();
            $this->activity->log('vehicle.deleted', $locked, null, ['plate' => $locked->plate], $actor);
        });
    }

    /** Plaka başka bir (silinmemiş) araçta kayıtlıysa kayıt sahibini gösteren hata verir. */
    public function assertPlateFree(string $plate, ?int $exceptVehicleId = null): void
    {
        $existing = Vehicle::query()
            ->with('customer:id,customer_no')
            ->where('plate', $plate)
            ->when($exceptVehicleId !== null, fn ($q) => $q->whereKeyNot($exceptVehicleId))
            ->first();

        if ($existing !== null) {
            $owner = $existing->customer?->customer_no;

            throw new BusinessRuleViolation(
                'Bu plaka zaten kayıtlı'.($owner ? " ({$owner} numaralı müşteride)" : '').'. Araç başka müşteriye geçtiyse araç kartından "Sahibini değiştir" kullanın.',
                'plate',
            );
        }
    }

    private function recordKmLocked(Vehicle $locked, int $km, bool $confirmRollback, ?Employee $actor, ?string $sourceType = null, ?int $sourceId = null): void
    {
        $rollback = $locked->current_km !== null && $km < $locked->current_km;

        if ($rollback && ! $confirmRollback) {
            throw new BusinessRuleViolation(
                'Kilometre son kayıttan ('.number_format($locked->current_km, 0, ',', '.').' km) düşük. Doğruysa onay kutusunu işaretleyin.',
                'current_km',
            );
        }

        $this->writeKm($locked, $km, $rollback, $actor, $sourceType, $sourceId);
    }

    private function writeKm(Vehicle $vehicle, int $km, bool $rollback, ?Employee $actor, ?string $sourceType = null, ?int $sourceId = null): void
    {
        VehicleKmLog::query()->create([
            'vehicle_id' => $vehicle->id,
            'km' => $km,
            'source_type' => $sourceType ?? self::KM_SOURCE_MANUAL,
            'source_id' => $sourceId,
            'is_rollback_warning' => $rollback,
            'recorded_by' => $actor?->id,
            'recorded_at' => now(),
        ]);

        $vehicle->forceFill(['current_km' => $km])->save();
    }

    /** @param  array<string, mixed>  $data */
    private function fill(Vehicle $vehicle, array $data, ?Employee $actor): void
    {
        foreach (self::FIELDS as $field) {
            $value = $data[$field] ?? null;
            $vehicle->{$field} = is_string($value) && trim($value) === '' ? null : $value;
        }

        $vehicle->model_id = $vehicle->brand_id === null
            ? null
            : $this->catalog->resolveModel((int) $vehicle->brand_id, isset($data['model_name']) ? (string) $data['model_name'] : null, $actor)?->id;

        $vehicle->updated_by = $actor?->id;
    }

    /** @return array<string, mixed> */
    private function snapshot(Vehicle $vehicle): array
    {
        return [
            'plate' => $vehicle->plate,
            'brand_id' => $vehicle->brand_id,
            'model_id' => $vehicle->model_id,
            'model_year' => $vehicle->model_year,
            'vin' => $vehicle->vin,
            'engine_no' => $vehicle->engine_no,
            'fuel_type' => $vehicle->fuel_type?->value,
            'transmission' => $vehicle->transmission?->value,
            'color' => $vehicle->color,
            'current_km' => $vehicle->current_km,
        ];
    }
}
