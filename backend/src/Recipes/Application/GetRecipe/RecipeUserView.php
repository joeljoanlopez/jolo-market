<?php

declare(strict_types=1);

namespace App\Recipes\Application\GetRecipe;

final readonly class RecipeUserView
{
    public function __construct(
        public string $id,
        public string $username,
    ) {
    }
}
