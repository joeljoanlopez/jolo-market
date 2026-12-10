<?php

declare(strict_types=1);

namespace App\Receipts\Application\GetMyReceipts;

final readonly class GetMyReceiptsQuery
{
    /**
     * @param string|null $listId only the receipts linked to this list of the actor (PD-189)
     */
    public function __construct(
        public string $actorId,
        public ?string $listId = null,
    ) {
    }
}
