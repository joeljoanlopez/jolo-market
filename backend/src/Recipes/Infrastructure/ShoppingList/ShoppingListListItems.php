<?php

declare(strict_types=1);

namespace App\Recipes\Infrastructure\ShoppingList;

use App\Recipes\Application\AddedToList;
use App\Recipes\Application\ListItems;
use App\Recipes\Application\RecipeListNotFound;
use App\Recipes\Domain\Model\FreeTextIngredient;
use App\Recipes\Domain\Model\Ingredient;
use App\Recipes\Domain\Model\ProductIngredient;
use App\Recipes\Domain\ValueObject\ListId;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\ValueObject\UserId;
use App\ShoppingList\Application\EditItems\AddIngredientsCommand;
use App\ShoppingList\Application\EditItems\AddIngredientsHandler;
use App\ShoppingList\Application\EditItems\IngredientToAdd;

/**
 * Adds the ingredients through ShoppingList's AddIngredients (E18.5), which owns the rule of what
 * is already in the list (PD-135), never through its domain (Deptrac).
 */
final readonly class ShoppingListListItems implements ListItems
{
    public function __construct(private AddIngredientsHandler $addIngredients)
    {
    }

    public function addIngredients(UserId $actorId, ListId $listId, array $ingredients): AddedToList
    {
        $toAdd = [];
        foreach ($ingredients as $ingredient) {
            $toAdd[] = self::toAdd($ingredient);
        }

        try {
            $result = ($this->addIngredients)(new AddIngredientsCommand($actorId->value(), $listId->value(), $toAdd));
        } catch (NotFound) {
            throw RecipeListNotFound::withId($listId->value());
        }

        return new AddedToList($result->added, $result->alreadyInList, $result->unavailable);
    }

    private static function toAdd(Ingredient $ingredient): IngredientToAdd
    {
        $content = $ingredient->content();
        $quantity = $ingredient->quantity()->value();

        return match (true) {
            $content instanceof ProductIngredient => IngredientToAdd::product($content->productId->value(), $quantity),
            $content instanceof FreeTextIngredient => IngredientToAdd::text($content->text->value(), $quantity),
            default => throw new \LogicException('An ingredient is free text or a product.'),
        };
    }
}
