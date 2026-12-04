<?php

declare(strict_types=1);

namespace App\Recipes\Application\GetMyRecipes;

/**
 * The recipe book (PD-138): the actor's own recipes and those shared with them, by link or through
 * a list, each ordered by name ignoring case and accents (PD-132).
 */
final readonly class MyRecipesView
{
    /**
     * @param list<RecipeSummary> $mine
     * @param list<RecipeSummary> $shared
     */
    public function __construct(
        public array $mine,
        public array $shared,
    ) {
    }
}
