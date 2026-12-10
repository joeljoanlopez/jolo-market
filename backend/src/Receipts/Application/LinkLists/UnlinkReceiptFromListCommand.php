<?php

declare(strict_types=1);

namespace App\Receipts\Application\LinkLists;

final readonly class UnlinkReceiptFromListCommand
{
    public function __construct(
        public string $actorId,
        public string $receiptId,
        public string $listId,
    ) {
    }
}
