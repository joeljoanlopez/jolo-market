<?php

declare(strict_types=1);

namespace App\Receipts\Application\ManageReceipt;

final readonly class DuplicateReceiptCommand
{
    public function __construct(
        public string $actorId,
        public string $receiptId,
    ) {
    }
}
