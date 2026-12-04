<?php

declare(strict_types=1);

namespace App\Recipes\Application\LinkLists;

final readonly class UnlinkRecipeFromListCommand
{
    public function __construct(
        public string $actorId,
        public string $recipeId,
        public string $listId,
    ) {
    }
}
