<?php

namespace App\Modules\Accounting\Support;

use App\Modules\Accounting\Enums\TransactionType;
use DateTimeInterface;

/** Cari deftere yazılacak tek hareket. Artı tutar borç (hesap sahibi borçlanır), eksi tutar alacaktır. */
final readonly class AccountEntry
{
    public function __construct(
        public int $accountId,
        public TransactionType $type,
        public string $amount,
        public DateTimeInterface $date,
        public string $description,
        public ?string $sourceType = null,
        public ?int $sourceId = null,
        public ?int $reversalOfId = null,
        public ?string $idempotencyKey = null,
    ) {}
}
