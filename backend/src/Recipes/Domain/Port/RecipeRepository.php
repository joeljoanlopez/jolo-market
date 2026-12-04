<?php

declare(strict_types=1);

namespace App\Recipes\Domain\Port;

use App\Recipes\Domain\Model\Recipe;
use App\Recipes\Domain\ValueObject\ListId;
use App\Recipes\Domain\ValueObject\RecipeId;
use App\Recipes\Domain\ValueObject\ShareToken;
use App\Shared\Domain\ValueObject\UserId;

interface RecipeRepository
{
    /**
     * Inserts a new recipe, or stores the changes of a loaded one with its recipients,
     * ingredients and linked lists.
     *
     * @throws RecipeChangedConcurrently when someone else saved the recipe after it was loaded
     *                                   (its stored version is no longer loadedVersion()), or deleted it
     */
    public function save(Recipe $recipe): void;

    /**
     * Deletes the recipe for everyone (PD-137).
     */
    public function remove(Recipe $recipe): void;

    public function findById(RecipeId $id): ?Recipe;

    public function findByShareToken(ShareToken $shareToken): ?Recipe;

    /**
     * @return list<Recipe> the recipes the user owns or follows by link, in no particular order
     */
    public function findByUser(UserId $userId): array;

    /**
     * @param list<ListId> $listIds
     *
     * @return list<Recipe> the recipes linked to any of the lists, each once, in no particular order
     */
    public function findLinkedToLists(array $listIds): array;
}
