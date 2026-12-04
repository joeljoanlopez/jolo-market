<?php

declare(strict_types=1);

namespace App\Recipes\Application\LinkLists;

use App\Recipes\Application\RecipeUpdater;
use App\Recipes\Domain\Model\Recipe;
use App\Recipes\Domain\Port\RecipeRepository;
use App\Recipes\Domain\ValueObject\ListId;
use App\Shared\Domain\Clock;
use App\Shared\Domain\ValueObject\InvalidUuid;
use App\Shared\Domain\ValueObject\UserId;

/**
 * PD-170: when a user leaves a list or is removed from it, the recipes they own are unlinked from
 * that list. Recipes of other owners stay linked. Running it again is safe.
 */
final readonly class UnlinkOwnerRecipesFromListHandler
{
    public function __construct(
        private RecipeUpdater $updater,
        private RecipeRepository $recipes,
        private Clock $clock,
    ) {
    }

    public function __invoke(UnlinkOwnerRecipesFromListCommand $command): void
    {
        try {
            $listId = ListId::fromString($command->listId);
            $owner = UserId::fromString($command->userId);
        } catch (InvalidUuid) {
            return;
        }

        foreach ($this->recipes->findLinkedToLists([$listId]) as $recipe) {
            if (!$recipe->isOwnedBy($owner)) {
                continue;
            }
            $this->updater->update($recipe->id()->value(), function (Recipe $recipe) use ($listId): void {
                $recipe->forgetList($listId, $this->clock->now());
            });
        }
    }
}
