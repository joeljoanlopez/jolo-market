<?php

declare(strict_types=1);

namespace App\Recipes\Application\CreateRecipe;

final readonly class CreateRecipeCommand
{
    public function __construct(
        public string $actorId,
        public string $name,
    ) {
    }
}
