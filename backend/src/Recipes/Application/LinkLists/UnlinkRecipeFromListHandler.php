<?php

declare(strict_types=1);

namespace App\Recipes\Application\LinkLists;

use App\Recipes\Application\RecipeUpdater;
use App\Recipes\Domain\Model\Recipe;
use App\Recipes\Domain\Model\RecipeNotFound;
use App\Recipes\Domain\ValueObject\ListId;
use App\Shared\Domain\Clock;
use App\Shared\Domain\ValueObject\InvalidUuid;
use App\Shared\Domain\ValueObject\UserId;

/**
 * PD-139: the owner unlinks the recipe from a list; its members lose it unless they follow it by
 * link. Unlinking a list that is not linked changes nothing.
 */
final readonly class UnlinkRecipeFromListHandler
{
    public function __construct(
        private RecipeUpdater $updater,
        private Clock $clock,
    ) {
    }

    public function __invoke(UnlinkRecipeFromListCommand $command): void
    {
        $actor = UserId::fromString($command->actorId);

        $this->updater->update($command->recipeId, function (Recipe $recipe) use ($actor, $command): void {
            if (!$recipe->isOwnedBy($actor)) {
                throw RecipeNotFound::withId($recipe->id()->value());
            }
            try {
                $listId = ListId::fromString($command->listId);
            } catch (InvalidUuid) {
                return;
            }

            $recipe->unlinkFromList($actor, $listId, $this->clock->now());
        });
    }
}
