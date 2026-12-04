<?php

declare(strict_types=1);

namespace App\Recipes\Application;

use App\Recipes\Domain\Model\Recipe;
use App\Recipes\Domain\Model\RecipeNotFound;
use App\Recipes\Domain\Port\RecipeChangedConcurrently;
use App\Recipes\Domain\Port\RecipeRepository;
use App\Recipes\Domain\ValueObject\RecipeId;
use App\Shared\Domain\ValueObject\InvalidUuid;

/**
 * Loads a recipe, applies one operation and saves it (PD-43), like ListUpdater. When someone else
 * saved the recipe first, the whole operation runs again on a fresh copy, so edits to different
 * ingredients or fields never undo each other and the user never sees a conflict.
 */
final readonly class RecipeUpdater
{
    public const int MAX_ATTEMPTS = 5;

    public function __construct(private RecipeRepository $recipes)
    {
    }

    /**
     * An unknown or malformed id is a RecipeNotFound.
     */
    public function load(string $recipeId): Recipe
    {
        try {
            $id = RecipeId::fromString($recipeId);
        } catch (InvalidUuid) {
            throw RecipeNotFound::withId($recipeId);
        }

        return $this->recipes->findById($id) ?? throw RecipeNotFound::withId($recipeId);
    }

    /**
     * @template T
     *
     * @param callable(Recipe): T $change
     *
     * @return T
     */
    public function update(string $recipeId, callable $change): mixed
    {
        return $this->updateLoaded(fn (): Recipe => $this->load($recipeId), $change);
    }

    /**
     * @template T
     *
     * @param callable(): Recipe  $load   runs again on every attempt
     * @param callable(Recipe): T $change
     *
     * @return T
     */
    public function updateLoaded(callable $load, callable $change): mixed
    {
        for ($attempt = 1;; ++$attempt) {
            $recipe = $load();
            $result = $change($recipe);
            if (!$recipe->hasUnsavedChanges()) {
                return $result;
            }

            try {
                $this->recipes->save($recipe);

                return $result;
            } catch (RecipeChangedConcurrently $changed) {
                if ($attempt >= self::MAX_ATTEMPTS) {
                    throw $changed;
                }
            }
        }
    }
}
