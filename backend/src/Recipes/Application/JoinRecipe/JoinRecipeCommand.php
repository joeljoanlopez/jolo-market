<?php

declare(strict_types=1);

namespace App\Recipes\Application\JoinRecipe;

final readonly class JoinRecipeCommand
{
    public function __construct(
        public string $actorId,
        public string $shareToken,
    ) {
    }
}
