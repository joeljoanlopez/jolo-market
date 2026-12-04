<?php

declare(strict_types=1);

namespace App\Recipes\Application\GetRecipe;

final readonly class GetRecipeQuery
{
    public function __construct(
        public string $actorId,
        public string $recipeId,
    ) {
    }
}
