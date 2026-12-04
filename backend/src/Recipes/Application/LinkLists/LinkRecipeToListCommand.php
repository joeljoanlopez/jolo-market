<?php

declare(strict_types=1);

namespace App\Recipes\Application\LinkLists;

final readonly class LinkRecipeToListCommand
{
    public function __construct(
        public string $actorId,
        public string $recipeId,
        public string $listId,
    ) {
    }
}
