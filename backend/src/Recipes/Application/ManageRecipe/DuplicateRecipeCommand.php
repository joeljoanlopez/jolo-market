<?php

declare(strict_types=1);

namespace App\Recipes\Application\ManageRecipe;

final readonly class DuplicateRecipeCommand
{
    public function __construct(
        public string $actorId,
        public string $recipeId,
    ) {
    }
}
