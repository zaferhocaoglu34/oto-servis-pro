<?php

namespace App\Modules\Platform\Exceptions;

use RuntimeException;

/**
 * İşletmenin paketindeki sayısal sınır doldu (örn. kullanıcı veya şube sayısı).
 */
class PlanLimitReached extends RuntimeException
{
    public static function for(string $featureKey, int $limit): self
    {
        $label = match ($featureKey) {
            'users.max' => 'kullanıcı',
            'branches.max' => 'şube',
            default => $featureKey,
        };

        return new self("Paketinizdeki {$label} sınırına ulaştınız ({$limit}). Daha fazlası için paketinizi yükseltin.");
    }
}
