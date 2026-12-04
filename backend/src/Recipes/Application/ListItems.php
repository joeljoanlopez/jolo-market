<?php

declare(strict_types=1);

namespace App\Recipes\Application;

use App\Recipes\Domain\Model\Ingredient;
use App\Recipes\Domain\ValueObject\ListId;
use App\Shared\Domain\ValueObject\UserId;

/**
 * Port to the ShoppingList context (E18.6): the list owns its items and the rule of which ones
 * are already present (PD-135).
 */
interface ListItems
{
    /**
     * @param list<Ingredient> $ingredients
     *
     * @throws RecipeListNotFound when the list is unknown or the actor is neither its owner nor a member
     */
    public function addIngredients(UserId $actorId, ListId $listId, array $ingredients): AddedToList;
}
