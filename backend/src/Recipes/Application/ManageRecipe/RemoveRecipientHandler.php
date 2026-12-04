<?php

declare(strict_types=1);

namespace App\Recipes\Application\ManageRecipe;

use App\Recipes\Application\RecipeUpdater;
use App\Recipes\Domain\Model\Recipe;
use App\Recipes\Domain\Model\RecipeNotFound;
use App\Recipes\Domain\Model\RecipientNotFound;
use App\Shared\Domain\Clock;
use App\Shared\Domain\ValueObject\InvalidUuid;
use App\Shared\Domain\ValueObject\UserId;

/**
 * PD-137: only the owner removes a recipient, who may follow the recipe again with a valid link.
 */
final readonly class RemoveRecipientHandler
{
    public function __construct(
        private RecipeUpdater $updater,
        private Clock $clock,
    ) {
    }

    public function __invoke(RemoveRecipientCommand $command): void
    {
        $actor = UserId::fromString($command->actorId);

        $this->updater->update($command->recipeId, function (Recipe $recipe) use ($actor, $command): void {
            // A malformed id is an unknown recipient, but only for the owner: anyone else gets
            // the recipe's 404 first (PD-15).
            if (!$recipe->isOwnedBy($actor)) {
                throw RecipeNotFound::withId($recipe->id()->value());
            }
            try {
                $recipient = UserId::fromString($command->userId);
            } catch (InvalidUuid) {
                throw RecipientNotFound::withId($command->userId);
            }

            $recipe->removeRecipient($actor, $recipient, $this->clock->now());
        });
    }
}
