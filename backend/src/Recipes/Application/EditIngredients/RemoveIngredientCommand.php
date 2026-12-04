<?php

declare(strict_types=1);

namespace App\Recipes\Application\EditIngredients;

final readonly class RemoveIngredientCommand
{
    public function __construct(
        public string $actorId,
        public string $recipeId,
        public string $ingredientId,
    ) {
    }
}
