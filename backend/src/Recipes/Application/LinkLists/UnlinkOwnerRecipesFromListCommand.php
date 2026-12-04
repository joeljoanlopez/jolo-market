<?php

declare(strict_types=1);

namespace App\Recipes\Application\LinkLists;

final readonly class UnlinkOwnerRecipesFromListCommand
{
    public function __construct(
        public string $listId,
        public string $userId,
    ) {
    }
}
