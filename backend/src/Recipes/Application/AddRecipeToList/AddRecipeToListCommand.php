<?php

declare(strict_types=1);

namespace App\Recipes\Application\AddRecipeToList;

final readonly class AddRecipeToListCommand
{
    public function __construct(
        public string $actorId,
        public string $recipeId,
        public string $listId,
    ) {
    }
}
