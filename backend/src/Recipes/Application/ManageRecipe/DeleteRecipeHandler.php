<?php

declare(strict_types=1);

namespace App\Recipes\Application\ManageRecipe;

use App\Recipes\Application\RecipeUpdater;
use App\Recipes\Domain\Port\RecipeRepository;
use App\Shared\Domain\ValueObject\UserId;

/**
 * PD-137: only the owner deletes the recipe, for everyone; the others then get a 404.
 */
final readonly class DeleteRecipeHandler
{
    public function __construct(
        private RecipeUpdater $updater,
        private RecipeRepository $recipes,
    ) {
    }

    public function __invoke(DeleteRecipeCommand $command): void
    {
        $recipe = $this->updater->load($command->recipeId);
        $recipe->delete(UserId::fromString($command->actorId));

        $this->recipes->remove($recipe);
    }
}
