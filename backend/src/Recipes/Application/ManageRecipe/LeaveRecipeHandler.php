<?php

declare(strict_types=1);

namespace App\Recipes\Application\ManageRecipe;

use App\Recipes\Application\RecipeAccess;
use App\Recipes\Application\RecipeUpdater;
use App\Recipes\Domain\Model\Recipe;
use App\Shared\Domain\Clock;
use App\Shared\Domain\ValueObject\UserId;

/**
 * PD-137: a recipient stops following the recipe and may follow it again with the link. A member
 * who reaches it only through a list cannot (PD-139).
 */
final readonly class LeaveRecipeHandler
{
    public function __construct(
        private RecipeUpdater $updater,
        private RecipeAccess $access,
        private Clock $clock,
    ) {
    }

    public function __invoke(LeaveRecipeCommand $command): void
    {
        $actor = UserId::fromString($command->actorId);

        $this->updater->update($command->recipeId, function (Recipe $recipe) use ($actor): void {
            $this->access->assertCanSee($recipe, $actor);
            $recipe->leave($actor, $this->clock->now());
        });
    }
}
