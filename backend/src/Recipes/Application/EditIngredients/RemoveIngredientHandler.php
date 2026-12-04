<?php

declare(strict_types=1);

namespace App\Recipes\Application\EditIngredients;

use App\Recipes\Application\RecipeAccess;
use App\Recipes\Application\RecipeUpdater;
use App\Recipes\Domain\Model\Recipe;
use App\Shared\Domain\Clock;
use App\Shared\Domain\ValueObject\UserId;

final readonly class RemoveIngredientHandler
{
    public function __construct(
        private RecipeUpdater $updater,
        private RecipeAccess $access,
        private Clock $clock,
    ) {
    }

    public function __invoke(RemoveIngredientCommand $command): void
    {
        $actor = UserId::fromString($command->actorId);

        $this->updater->update($command->recipeId, function (Recipe $recipe) use ($actor, $command): void {
            $this->access->assertCanSee($recipe, $actor);
            $recipe->removeIngredient(IngredientReference::parse($command->ingredientId), $this->clock->now());
        });
    }
}
