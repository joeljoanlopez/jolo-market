<?php

declare(strict_types=1);

namespace App\Recipes\Application\JoinRecipe;

use App\Recipes\Application\RecipeUpdater;
use App\Recipes\Domain\Model\Recipe;
use App\Recipes\Domain\Port\RecipeRepository;
use App\Recipes\Domain\ValueObject\InvalidShareToken;
use App\Recipes\Domain\ValueObject\ShareToken;
use App\Shared\Domain\Clock;
use App\Shared\Domain\ValueObject\UserId;

/**
 * Opening the secret link saves the recipe in the actor's recipe book as shared (PD-136):
 * idempotent, and a no-op for the owner. An unknown, malformed or regenerated link is not valid.
 */
final readonly class JoinRecipeHandler
{
    public function __construct(
        private RecipeUpdater $updater,
        private RecipeRepository $recipes,
        private Clock $clock,
    ) {
    }

    /**
     * @return string the id of the recipe
     */
    public function __invoke(JoinRecipeCommand $command): string
    {
        try {
            $token = ShareToken::fromString($command->shareToken);
        } catch (InvalidShareToken) {
            throw RecipeLinkNotValid::create();
        }
        $actor = UserId::fromString($command->actorId);

        // Looked up by token on every attempt, so a link regenerated meanwhile no longer works.
        return $this->updater->updateLoaded(
            fn (): Recipe => $this->recipes->findByShareToken($token) ?? throw RecipeLinkNotValid::create(),
            function (Recipe $recipe) use ($actor): string {
                $recipe->join($actor, $this->clock->now());

                return $recipe->id()->value();
            },
        );
    }
}
