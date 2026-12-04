<?php

declare(strict_types=1);

namespace App\Recipes\Infrastructure\Api;

use App\Recipes\Application\GetMyRecipes\MyRecipesView;
use App\Recipes\Application\GetMyRecipes\RecipeSummary;
use App\Recipes\Application\GetRecipe\IngredientView;
use App\Recipes\Application\GetRecipe\RecipeUserView;
use App\Recipes\Application\GetRecipe\RecipeView;
use App\Recipes\Application\UserList;

final class RecipeJson
{
    /**
     * @return array<string, mixed>
     */
    public static function book(MyRecipesView $book): array
    {
        return [
            'mine' => array_map(self::summary(...), $book->mine),
            'shared' => array_map(self::summary(...), $book->shared),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function of(RecipeView $recipe): array
    {
        return [
            'id' => $recipe->id,
            'name' => $recipe->name,
            'role' => $recipe->role,
            'version' => $recipe->version,
            'owner' => self::user($recipe->owner),
            'ingredients' => array_map(self::ingredient(...), $recipe->ingredients),
            'shareToken' => $recipe->shareToken,
            'recipients' => array_map(self::user(...), $recipe->recipients),
            'linkedLists' => array_map(self::list(...), $recipe->linkedLists),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function summary(RecipeSummary $summary): array
    {
        return [
            'id' => $summary->id,
            'name' => $summary->name,
            'ingredientCount' => $summary->ingredientCount,
            'ownerUsername' => $summary->ownerUsername,
            'lists' => array_map(self::list(...), $summary->lists),
        ];
    }

    /**
     * @return array{id: string, name: string}
     */
    private static function list(UserList $list): array
    {
        return ['id' => $list->id, 'name' => $list->name];
    }

    /**
     * @return array{id: string, username: string}
     */
    private static function user(RecipeUserView $user): array
    {
        return ['id' => $user->id, 'username' => $user->username];
    }

    /**
     * @return array<string, mixed>
     */
    private static function ingredient(IngredientView $ingredient): array
    {
        $product = $ingredient->product;

        return [
            'id' => $ingredient->id,
            'quantity' => $ingredient->quantity,
            'type' => $ingredient->type,
            'text' => $ingredient->text,
            'product' => null === $product ? null : [
                'id' => $product->id,
                'name' => $product->name,
                'brand' => $product->brand,
                'supermarketId' => $product->supermarketId,
                'supermarketName' => $product->supermarketName,
                'priceCents' => $product->priceCents,
                'imageUrl' => $product->imageUrl,
                'available' => $product->available,
            ],
        ];
    }
}
