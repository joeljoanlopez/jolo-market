<?php

declare(strict_types=1);

namespace App\Recipes\Application\LinkLists;

use App\Recipes\Application\RecipeUpdater;
use App\Recipes\Domain\Model\Recipe;
use App\Recipes\Domain\Port\RecipeRepository;
use App\Recipes\Domain\ValueObject\ListId;
use App\Shared\Domain\Clock;
use App\Shared\Domain\ValueObject\InvalidUuid;

/**
 * PD-139: when a list is deleted, its recipes are unlinked from it, not deleted. Running it again
 * is safe.
 */
final readonly class RemoveLinksOfListHandler
{
    public function __construct(
        private RecipeUpdater $updater,
        private RecipeRepository $recipes,
        private Clock $clock,
    ) {
    }

    public function __invoke(RemoveLinksOfListCommand $command): void
    {
        try {
            $listId = ListId::fromString($command->listId);
        } catch (InvalidUuid) {
            return;
        }

        foreach ($this->recipes->findLinkedToLists([$listId]) as $recipe) {
            $this->updater->update($recipe->id()->value(), function (Recipe $recipe) use ($listId): void {
                $recipe->forgetList($listId, $this->clock->now());
            });
        }
    }
}
