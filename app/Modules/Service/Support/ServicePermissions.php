<?php

namespace App\Modules\Service\Support;

use App\Modules\Core\Models\Employee;
use App\Modules\Panel\Http\Middleware\RequirePermission;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Service\Models\ServiceOrder;

/**
 * Servis ekranlarındaki yetki kararları tek yerde: danışman (servis.yonet) her şeyi yapar,
 * atanan teknisyen (servis.atanan) yalnız görebildiği serviste satır ekler ve iş durumlarını ilerletir.
 */
class ServicePermissions
{
    public static function manages(Employee $employee): bool
    {
        return RequirePermission::allows($employee, ['servis.yonet']);
    }

    public static function works(Employee $employee): bool
    {
        return RequirePermission::allows($employee, ['servis.yonet', 'servis.atanan']);
    }

    public static function mayEnter(Employee $employee, ServiceStatus $target): bool
    {
        return self::manages($employee)
            || ($target->technicianMayEnter() && RequirePermission::allows($employee, ['servis.atanan']));
    }

    /** @return list<ServiceStatus> */
    public static function availableTransitions(Employee $employee, ServiceOrder $order): array
    {
        return array_values(array_filter($order->status->next(), fn (ServiceStatus $s) => self::mayEnter($employee, $s)));
    }
}
