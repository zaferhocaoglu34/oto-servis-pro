<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Core\Exceptions\BusinessRuleViolation;

/** Eksi stok izni kapalıyken çıkış, depodaki miktarı aşıyor. Mesaj hangi parçanın ne kadar eksik olduğunu söyler. */
class InsufficientStock extends BusinessRuleViolation
{
    /** @param  list<string>  $lines */
    public function __construct(public readonly array $lines, string $field = 'form')
    {
        parent::__construct('Stok yetersiz: '.implode('; ', $lines).'.', $field);
    }
}
