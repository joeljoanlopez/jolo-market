<?php

declare(strict_types=1);

namespace App\Recipes\Application\ManageRecipe;

use App\Recipes\Application\RecipeAccess;
use App\Recipes\Application\RecipeUpdater;
use App\Recipes\Domain\Port\RecipeRepository;
use App\Recipes\Domain\Port\ShareTokenGenerator;
use App\Recipes\Domain\ValueObject\IngredientId;
use App\Recipes\Domain\ValueObject\RecipeId;
use App\Shared\Domain\Clock;
use App\Shared\Domain\IdGenerator;
use App\Shared\Domain\ValueObject\UserId;

/**
 * PD-171: anyone who can see the recipe copies it into an independent recipe of their own, with
 * the same name and ingredients, not shared and not linked. The original does not change.
 */
final readonly class DuplicateRecipeHandler
{
    public function __construct(
        private RecipeUpdater $updater,
        private RecipeAccess $access,
        private RecipeRepository $recipes,
        private ShareTokenGenerator $tokens,
        private IdGenerator $ids,
        private Clock $clock,
    ) {
    }

    /**
     * @return string the id of the copy
     */
    public function __invoke(DuplicateRecipeCommand $command): string
    {
        $actor = UserId::fromString($command->actorId);
        $recipe = $this->updater->load($command->recipeId);
        $this->access->assertCanSee($recipe, $actor);

        $copy = $recipe->duplicate(
            RecipeId::fromString($this->ids->generate()->value()),
            $actor,
            $this->tokens->generate(),
            array_map(fn (): IngredientId => IngredientId::fromString($this->ids->generate()->value()), $recipe->ingredients()),
            $this->clock->now(),
        );
        $this->recipes->save($copy);

        return $copy->id()->value();
    }
}
