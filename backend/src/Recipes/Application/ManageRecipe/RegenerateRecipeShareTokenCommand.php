<?php

declare(strict_types=1);

namespace App\Recipes\Application\ManageRecipe;

final readonly class RegenerateRecipeShareTokenCommand
{
    public function __construct(
        public string $actorId,
        public string $recipeId,
    ) {
    }
}
