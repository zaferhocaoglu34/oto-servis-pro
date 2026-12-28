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

    /** Teslim edilmiş servisi revize etme (sahip ve yönetici). */
    public static function revises(Employee $employee): bool
    {
        return RequirePermission::allows($employee, ['servis.revize']) && self::manages($employee);
    }

    /** Satır fiyatlarını ve servis toplamını görme; teknisyen göremez. */
    public static function seesPrices(Employee $employee): bool
    {
        return RequirePermission::allows($employee, ['servis.goruntule']);
    }

    /** Servisi kapatma ve kapanmış servisi geri alma (Aşama 8). */
    public static function closes(Employee $employee): bool
    {
        return self::manages($employee) && RequirePermission::allows($employee, ['servis.kapat']);
    }

    public static function mayEnter(Employee $employee, ServiceStatus $target, ?ServiceStatus $from = null): bool
    {
        // "Teslime hazır" mali kapanıştır; ondan geri dönüş ve iptal de cari borcu geri alır.
        if ($target === ServiceStatus::Ready || ($from === ServiceStatus::Ready && $target !== ServiceStatus::Delivered)) {
            return self::closes($employee);
        }

        return self::manages($employee)
            || ($target->technicianMayEnter() && RequirePermission::allows($employee, ['servis.atanan']));
    }

    /** @return list<ServiceStatus> */
    public static function availableTransitions(Employee $employee, ServiceOrder $order): array
    {
        return array_values(array_filter($order->status->next(), fn (ServiceStatus $s) => self::mayEnter($employee, $s, $order->status)));
    }
}
