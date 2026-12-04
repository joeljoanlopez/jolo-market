<?php

declare(strict_types=1);

namespace App\Recipes\Application\LinkLists;

use App\Recipes\Application\RecipeListNotFound;
use App\Recipes\Application\RecipeUpdater;
use App\Recipes\Application\UserLists;
use App\Recipes\Domain\Model\Recipe;
use App\Recipes\Domain\Model\RecipeNotFound;
use App\Recipes\Domain\ValueObject\ListId;
use App\Shared\Domain\Clock;
use App\Shared\Domain\ValueObject\InvalidUuid;
use App\Shared\Domain\ValueObject\UserId;

/**
 * PD-139: the owner links the recipe to a list they own or have joined, so its members get it.
 */
final readonly class LinkRecipeToListHandler
{
    public function __construct(
        private RecipeUpdater $updater,
        private UserLists $lists,
        private Clock $clock,
    ) {
    }

    public function __invoke(LinkRecipeToListCommand $command): void
    {
        $actor = UserId::fromString($command->actorId);

        $this->updater->update($command->recipeId, function (Recipe $recipe) use ($actor, $command): void {
            // The owner-only check of the recipe comes before the list's (PD-15).
            if (!$recipe->isOwnedBy($actor)) {
                throw RecipeNotFound::withId($recipe->id()->value());
            }
            $recipe->linkToList($actor, $this->usableList($actor, $command->listId), $this->clock->now());
        });
    }

    private function usableList(UserId $actor, string $listId): ListId
    {
        try {
            $id = ListId::fromString($listId);
        } catch (InvalidUuid) {
            throw RecipeListNotFound::withId($listId);
        }
        if (!$this->lists->canAccess($actor, $id)) {
            throw RecipeListNotFound::withId($listId);
        }

        return $id;
    }
}
