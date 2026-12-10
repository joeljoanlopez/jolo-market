<?php

declare(strict_types=1);

namespace App\Receipts\Application\LinkLists;

final readonly class RemoveReceiptLinksOfListCommand
{
    public function __construct(
        public string $listId,
    ) {
    }
}
