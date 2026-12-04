<?php

declare(strict_types=1);

namespace App\Recipes\Application\GetMyRecipes;

final readonly class GetMyRecipesQuery
{
    public function __construct(
        public string $actorId,
    ) {
    }
}
