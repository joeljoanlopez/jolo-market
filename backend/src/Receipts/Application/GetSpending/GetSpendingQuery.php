<?php

declare(strict_types=1);

namespace App\Receipts\Application\GetSpending;

final readonly class GetSpendingQuery
{
    /**
     * @param string|null $listId the spending of this list of the actor instead of the personal one
     */
    public function __construct(
        public string $actorId,
        public ?string $listId = null,
    ) {
    }
}
