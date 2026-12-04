<?php

declare(strict_types=1);

namespace App\Recipes\Application\CreateRecipe;

use App\Recipes\Domain\Model\Recipe;
use App\Recipes\Domain\Port\RecipeRepository;
use App\Recipes\Domain\Port\ShareTokenGenerator;
use App\Recipes\Domain\ValueObject\RecipeId;
use App\Recipes\Domain\ValueObject\RecipeName;
use App\Shared\Domain\Clock;
use App\Shared\Domain\IdGenerator;
use App\Shared\Domain\ValueObject\UserId;

/**
 * A new recipe of the actor's recipe book, with its own secret link (PD-136).
 */
final readonly class CreateRecipeHandler
{
    public function __construct(
        private RecipeRepository $recipes,
        private ShareTokenGenerator $tokens,
        private IdGenerator $ids,
        private Clock $clock,
    ) {
    }

    /**
     * @return string the id of the new recipe
     */
    public function __invoke(CreateRecipeCommand $command): string
    {
        $recipe = Recipe::create(
            RecipeId::fromString($this->ids->generate()->value()),
            UserId::fromString($command->actorId),
            RecipeName::fromString($command->name),
            $this->tokens->generate(),
            $this->clock->now(),
        );
        $this->recipes->save($recipe);

        return $recipe->id()->value();
    }
}
