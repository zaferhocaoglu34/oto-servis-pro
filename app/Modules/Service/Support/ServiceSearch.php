<?php

namespace App\Modules\Service\Support;

use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\DocumentNumbers;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Vehicle\Models\Vehicle;
use App\Modules\Vehicle\Support\PlateNumber;
use Illuminate\Database\Eloquent\Builder;

/**
 * Servis arama: takip no (tam ya da yalnız sıra numarası) ve plaka öneki. Sonuçlar personelin
 * görebildiği servislerle sınırlıdır.
 */
class ServiceSearch
{
    public function __construct(private readonly DocumentNumbers $numbers) {}

    /** @return Builder<ServiceOrder> */
    public function query(string $term, Employee $employee): Builder
    {
        $term = trim($term);
        $query = ServiceOrder::query()->visibleTo($employee);

        if ($term === '') {
            return $query;
        }

        $upper = mb_strtoupper(str_replace(' ', '', $term), 'UTF-8');
        $candidates = [$upper];

        if (preg_match('/^\d{1,9}$/', $upper)) {
            $candidates = array_merge($candidates, $this->numbers->candidates('service_order', (int) $upper));
        }

        $plate = PlateNumber::normalize($term);

        return $query->where(function (Builder $q) use ($candidates, $plate): void {
            $q->whereIn('tracking_no', $candidates);

            if (mb_strlen($plate) >= 2) {
                $q->orWhereIn('vehicle_id', Vehicle::withTrashed()->select('id')->where('plate', 'like', addcslashes($plate, '%_\\').'%'));
            }
        });
    }
}
