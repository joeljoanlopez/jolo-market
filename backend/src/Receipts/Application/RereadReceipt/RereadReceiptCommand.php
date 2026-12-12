<?php

declare(strict_types=1);

namespace App\Receipts\Application\RereadReceipt;

final readonly class RereadReceiptCommand
{
    public function __construct(
        public string $actorId,
        public string $receiptId,
    ) {
    }
}
