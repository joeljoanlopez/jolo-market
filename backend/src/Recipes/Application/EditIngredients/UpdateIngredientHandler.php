<?php

declare(strict_types=1);

namespace App\Recipes\Application\EditIngredients;

use App\Recipes\Application\RecipeAccess;
use App\Recipes\Application\RecipeUpdater;
use App\Recipes\Domain\Model\Recipe;
use App\Recipes\Domain\ValueObject\IngredientQuantity;
use App\Shared\Domain\Clock;
use App\Shared\Domain\ValueObject\UserId;

/**
 * Changes the quantity of an ingredient (PD-133), also of an unavailable product.
 */
final readonly class UpdateIngredientHandler
{
    public function __construct(
        private RecipeUpdater $updater,
        private RecipeAccess $access,
        private Clock $clock,
    ) {
    }

    public function __invoke(UpdateIngredientCommand $command): void
    {
        $actor = UserId::fromString($command->actorId);
        $quantity = IngredientQuantity::of($command->quantity);

        $this->updater->update($command->recipeId, function (Recipe $recipe) use ($actor, $command, $quantity): void {
            $this->access->assertCanSee($recipe, $actor);
            $recipe->changeIngredientQuantity(IngredientReference::parse($command->ingredientId), $quantity, $this->clock->now());
        });
    }
}
