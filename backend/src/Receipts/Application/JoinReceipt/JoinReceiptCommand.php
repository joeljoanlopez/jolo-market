<?php

declare(strict_types=1);

namespace App\Receipts\Application\JoinReceipt;

final readonly class JoinReceiptCommand
{
    public function __construct(
        public string $actorId,
        public string $shareToken,
    ) {
    }
}
