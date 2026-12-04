<?php

declare(strict_types=1);

namespace App\Recipes\Application\AddRecipeToList;

use App\Recipes\Application\AddedToList;
use App\Recipes\Application\ListItems;
use App\Recipes\Application\RecipeAccess;
use App\Recipes\Application\RecipeListNotFound;
use App\Recipes\Application\RecipeUpdater;
use App\Recipes\Domain\ValueObject\ListId;
use App\Shared\Domain\ValueObject\InvalidUuid;
use App\Shared\Domain\ValueObject\UserId;

/**
 * "Añadir a la lista" (PD-135, PD-138): copies the ingredients to a list the actor owns or has
 * joined. ShoppingList decides which ones are already there. The recipe does not change.
 */
final readonly class AddRecipeToListHandler
{
    public function __construct(
        private RecipeUpdater $updater,
        private RecipeAccess $access,
        private ListItems $listItems,
    ) {
    }

    public function __invoke(AddRecipeToListCommand $command): AddedToList
    {
        $actor = UserId::fromString($command->actorId);
        $recipe = $this->updater->load($command->recipeId);
        $this->access->assertCanSee($recipe, $actor);

        try {
            $listId = ListId::fromString($command->listId);
        } catch (InvalidUuid) {
            throw RecipeListNotFound::withId($command->listId);
        }

        return $this->listItems->addIngredients($actor, $listId, $recipe->ingredients());
    }
}
