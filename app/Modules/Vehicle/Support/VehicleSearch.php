<?php

namespace App\Modules\Vehicle\Support;

use App\Modules\Vehicle\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;

/**
 * Araç araması: plaka önek eşleşmesi (34AB → 34ABC123) ve şasi no tam / önek eşleşmesi, ikisi de indeksli.
 */
class VehicleSearch
{
    /** @return Builder<Vehicle> */
    public function query(string $term): Builder
    {
        $query = Vehicle::query();
        $plate = PlateNumber::normalize($term);

        if ($plate === '') {
            return trim($term) === '' ? $query : $query->whereRaw('1 = 0');
        }

        $vin = PlateNumber::normalizeVin($term);

        return $query->where(function (Builder $q) use ($plate, $vin): void {
            $q->where('plate', 'like', addcslashes($plate, '%_\\').'%');

            if (strlen($vin) >= 8) {
                $q->orWhere('vin', 'like', addcslashes($vin, '%_\\').'%');
            }
        });
    }
}
