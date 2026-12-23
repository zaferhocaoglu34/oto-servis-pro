<?php

namespace App\Modules\Service\Support;

use App\Modules\Core\Models\Employee;
use App\Modules\Panel\Http\Middleware\RequirePermission;
use App\Modules\Service\Models\ServiceOrder;
use Illuminate\Database\Eloquent\Collection;

/** Müşteri ve araç kartlarındaki servis geçmişi listesi (personelin görebildiği kayıtlarla sınırlı). */
class ServiceHistory
{
    public const LIMIT = 20;

    /** @return Collection<int, ServiceOrder>|null İzin yoksa null (kart gösterilmez). */
    public static function forVehicle(Employee $employee, int $vehicleId): ?Collection
    {
        return self::query($employee, 'vehicle_id', $vehicleId);
    }

    /** @return Collection<int, ServiceOrder>|null */
    public static function forCustomer(Employee $employee, int $customerId): ?Collection
    {
        return self::query($employee, 'customer_id', $customerId);
    }

    /** @return Collection<int, ServiceOrder>|null */
    private static function query(Employee $employee, string $column, int $id): ?Collection
    {
        if (! RequirePermission::allows($employee, ['servis.goruntule', 'servis.atanan'])) {
            return null;
        }

        return ServiceOrder::query()->visibleTo($employee)
            ->with(['vehicle:id,plate', 'branch:id,name'])
            ->where($column, $id)
            ->latest('received_at')->latest('id')
            ->limit(self::LIMIT)
            ->get();
    }
}
