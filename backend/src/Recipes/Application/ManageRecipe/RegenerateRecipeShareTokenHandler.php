<?php

declare(strict_types=1);

namespace App\Recipes\Application\ManageRecipe;

use App\Recipes\Application\RecipeUpdater;
use App\Recipes\Domain\Model\Recipe;
use App\Recipes\Domain\Port\ShareTokenGenerator;
use App\Shared\Domain\Clock;
use App\Shared\Domain\ValueObject\UserId;

/**
 * PD-137: the owner replaces the link; the old one stops working and the recipients stay.
 */
final readonly class RegenerateRecipeShareTokenHandler
{
    public function __construct(
        private RecipeUpdater $updater,
        private ShareTokenGenerator $tokens,
        private Clock $clock,
    ) {
    }

    /**
     * @return string the new share token
     */
    public function __invoke(RegenerateRecipeShareTokenCommand $command): string
    {
        $actor = UserId::fromString($command->actorId);
        // Generated once, so a retry keeps the same token (PD-43).
        $token = $this->tokens->generate();

        $this->updater->update($command->recipeId, function (Recipe $recipe) use ($actor, $token): void {
            $recipe->regenerateShareToken($actor, $token, $this->clock->now());
        });

        return $token->value();
    }
}
