<?php

declare(strict_types=1);

namespace App\Recipes\Application\LinkLists;

final readonly class RemoveLinksOfListCommand
{
    public function __construct(
        public string $listId,
    ) {
    }
}
