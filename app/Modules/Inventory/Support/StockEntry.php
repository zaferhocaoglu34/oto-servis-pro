<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Inventory\Enums\MovementType;

/**
 * Stok defterine yazılacak tek hareket isteği. quantity işaretlidir (giriş artı, çıkış eksi).
 * unitCost boşsa ürünün güncel ortalama maliyeti kullanılır.
 */
final class StockEntry
{
    public function __construct(
        public readonly int $productId,
        public readonly int $warehouseId,
        public readonly MovementType $type,
        public readonly string $quantity,
        public readonly ?string $unitCost = null,
        public readonly ?string $sourceType = null,
        public readonly ?int $sourceId = null,
        public readonly ?string $note = null,
        public readonly ?int $reversalOfId = null,
    ) {}
}
