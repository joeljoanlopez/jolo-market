<?php

declare(strict_types=1);

namespace App\Recipes\Application\ManageRecipe;

use App\Recipes\Application\RecipeAccess;
use App\Recipes\Application\RecipeUpdater;
use App\Recipes\Domain\Model\Recipe;
use App\Recipes\Domain\ValueObject\RecipeName;
use App\Shared\Domain\Clock;
use App\Shared\Domain\ValueObject\UserId;

/**
 * PD-137, PD-139: the owner, the recipients and the members of a linked list rename it.
 */
final readonly class RenameRecipeHandler
{
    public function __construct(
        private RecipeUpdater $updater,
        private RecipeAccess $access,
        private Clock $clock,
    ) {
    }

    public function __invoke(RenameRecipeCommand $command): void
    {
        $actor = UserId::fromString($command->actorId);
        $name = RecipeName::fromString($command->name);

        $this->updater->update($command->recipeId, function (Recipe $recipe) use ($actor, $name): void {
            $this->access->assertCanSee($recipe, $actor);
            $recipe->rename($name, $this->clock->now());
        });
    }
}
