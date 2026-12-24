<?php

namespace App\Modules\Accounting\Support;

use App\Modules\Accounting\Enums\CashMovementType;
use DateTimeInterface;

/** Kasa defterine yazılacak tek hareket: giriş artı, çıkış eksi. */
final readonly class CashEntry
{
    public function __construct(
        public int $accountId,
        public CashMovementType $type,
        public string $amount,
        public DateTimeInterface $date,
        public ?string $description = null,
        public ?string $sourceType = null,
        public ?int $sourceId = null,
        public ?int $reversalOfId = null,
        public ?string $idempotencyKey = null,
    ) {}
}
