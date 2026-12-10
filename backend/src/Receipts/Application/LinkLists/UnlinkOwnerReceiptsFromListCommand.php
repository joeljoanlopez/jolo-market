<?php

declare(strict_types=1);

namespace App\Receipts\Application\LinkLists;

final readonly class UnlinkOwnerReceiptsFromListCommand
{
    public function __construct(
        public string $listId,
        public string $userId,
    ) {
    }
}
