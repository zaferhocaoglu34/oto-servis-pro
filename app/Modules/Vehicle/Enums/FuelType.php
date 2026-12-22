<?php

namespace App\Modules\Vehicle\Enums;

/**
 * Araç yakıt tipi.
 */
enum FuelType: string
{
    case Gasoline = 'gasoline';
    case Diesel = 'diesel';
    case Lpg = 'lpg';
    case Hybrid = 'hybrid';
    case Electric = 'electric';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Gasoline => 'Benzin',
            self::Diesel => 'Dizel',
            self::Lpg => 'Benzin + LPG',
            self::Hybrid => 'Hibrit',
            self::Electric => 'Elektrik',
            self::Other => 'Diğer',
        };
    }
}
