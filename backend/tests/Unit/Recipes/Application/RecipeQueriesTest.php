<?php

declare(strict_types=1);

namespace App\Tests\Unit\Recipes\Application;

use App\Recipes\Application\GetMyRecipes\GetMyRecipesHandler;
use App\Recipes\Application\GetMyRecipes\GetMyRecipesQuery;
use App\Recipes\Application\GetMyRecipes\MyRecipesView;
use App\Recipes\Application\GetMyRecipes\RecipeSummary;
use App\Recipes\Application\GetRecipe\GetRecipeHandler;
use App\Recipes\Application\GetRecipe\GetRecipeQuery;
use App\Recipes\Application\GetRecipe\IngredientProductView;
use App\Recipes\Application\GetRecipe\IngredientView;
use App\Recipes\Application\GetRecipe\RecipeUserView;
use App\Recipes\Application\GetRecipe\RecipeView;
use App\Recipes\Application\UserList;
use App\Recipes\Domain\Model\RecipeNotFound;
use App\Tests\Support\Recipes\InMemoryRecipeProductCatalog;
use App\Tests\Support\Recipes\SequentialShareTokenGenerator;
use PHPUnit\Framework\Attributes\Test;

final class RecipeQueriesTest extends RecipeHandlersTestCase
{
    #[Test]
    public function my_recipes_are_ordered_by_name_ignoring_case_and_accents(): void
    {
        $zanahoria = $this->createRecipe(name: 'zanahorias');
        $albondigas = $this->createRecipe(name: 'Álbondigas');
        $arroz = $this->createRecipe(name: 'arroz');
        $this->addText($arroz, 'sal');
        $this->addText($arroz, 'arroz');

        $view = $this->myRecipes(self::MARIA);

        self::assertEquals(new MyRecipesView([
            new RecipeSummary($albondigas, 'Álbondigas', 0, 'maria', []),
            new RecipeSummary($arroz, 'arroz', 2, 'maria', []),
            new RecipeSummary($zanahoria, 'zanahorias', 0, 'maria', []),
        ], []), $view);
    }

    #[Test]
    public function the_owner_sees_the_lists_their_recipe_is_linked_to(): void
    {
        $this->linkedRecipe();

        self::assertEquals([new UserList(self::WEEKLY, 'Compra semanal')], $this->myRecipes(self::MARIA)->mine[0]->lists);
    }

    #[Test]
    public function shared_recipes_show_the_owner_and_the_lists_they_arrive_through(): void
    {
        $byLink = $this->sharedRecipe('Paella');
        $byList = $this->linkedRecipe('Cocido');
        $both = $this->linkedRecipe('Bacalao');
        $this->joinRecipe(self::PEDRO, $both);
        $this->joinRecipe(self::PEDRO, $byLink);
        $this->createRecipe(self::JOAN, 'Otra de Joan');

        $view = $this->myRecipes(self::PEDRO);

        self::assertSame([], $view->mine);
        self::assertEquals([
            new RecipeSummary($both, 'Bacalao', 0, 'maria', [new UserList(self::WEEKLY, 'Compra semanal')]),
            new RecipeSummary($byList, 'Cocido', 0, 'maria', [new UserList(self::WEEKLY, 'Compra semanal')]),
            new RecipeSummary($byLink, 'Paella', 0, 'maria', []),
        ], $view->shared);
    }

    #[Test]
    public function a_user_without_recipes_has_an_empty_book(): void
    {
        self::assertEquals(new MyRecipesView([], []), $this->myRecipes(self::LAIA));
    }

    #[Test]
    public function the_owner_sees_the_link_the_recipients_and_the_linked_lists(): void
    {
        $recipeId = $this->sharedRecipe();
        $this->linkToList(self::MARIA, $recipeId, self::WEEKLY);
        $salt = $this->addText($recipeId, 'sal', quantity: 2);
        $lentils = $this->addProduct($recipeId, self::LENTILS, quantity: 3);

        $view = $this->getRecipe(self::MARIA, $recipeId);

        self::assertEquals(new RecipeView(
            $recipeId,
            'Lentejas',
            RecipeView::OWNER,
            $this->recipe($recipeId)->version(),
            new RecipeUserView(self::MARIA, 'maria'),
            [
                new IngredientView($salt, 2, IngredientView::TEXT, 'sal', null),
                new IngredientView($lentils, 3, IngredientView::PRODUCT, null, new IngredientProductView(self::LENTILS, 'Lentejas pardinas', null, 'mercadona', 'Mercadona', 189, null, true)),
            ],
            SequentialShareTokenGenerator::nth(1),
            [new RecipeUserView(self::JOAN, 'joan')],
            [new UserList(self::WEEKLY, 'Compra semanal')],
        ), $view);
    }

    #[Test]
    public function recipients_and_list_members_do_not_see_the_link_the_recipients_or_the_lists(): void
    {
        $recipeId = $this->sharedRecipe();
        $this->linkToList(self::MARIA, $recipeId, self::WEEKLY);

        foreach ([self::JOAN => RecipeView::RECIPIENT, self::PEDRO => RecipeView::LIST_MEMBER] as $actor => $role) {
            $view = $this->getRecipe($actor, $recipeId);
            self::assertSame($role, $view->role);
            self::assertNull($view->shareToken);
            self::assertSame([], $view->recipients);
            self::assertSame([], $view->linkedLists);
            self::assertEquals(new RecipeUserView(self::MARIA, 'maria'), $view->owner);
        }
    }

    #[Test]
    public function an_unavailable_or_unknown_product_is_flagged_as_not_available(): void
    {
        $recipeId = $this->createRecipe();
        $this->addProduct($recipeId, self::CHORIZO);
        $this->catalog->add(self::CHORIZO, 'Chorizo', 260, available: false, brand: 'Hacendado');

        $products = array_map(static fn (IngredientView $ingredient): ?IngredientProductView => $ingredient->product, $this->getRecipe(self::MARIA, $recipeId)->ingredients);

        self::assertEquals([new IngredientProductView(self::CHORIZO, 'Chorizo', 'Hacendado', 'mercadona', 'Mercadona', 260, null, false)], $products);
    }

    #[Test]
    public function a_product_missing_from_the_catalog_has_no_data_and_is_not_available(): void
    {
        $recipeId = $this->createRecipe();
        $this->addProduct($recipeId, self::CHORIZO);
        $this->catalog = new InMemoryRecipeProductCatalog();

        $view = $this->getRecipe(self::MARIA, $recipeId);

        self::assertEquals(new IngredientProductView(self::CHORIZO, null, null, null, null, null, null, false), $view->ingredients[0]->product);
    }

    #[Test]
    public function a_stranger_or_an_unknown_recipe_is_not_found(): void
    {
        $recipeId = $this->sharedRecipe();

        foreach ([[self::LAIA, $recipeId], [self::MARIA, self::UNKNOWN_RECIPE], [self::MARIA, 'bad-id']] as [$actor, $id]) {
            try {
                $this->getRecipe($actor, $id);
                self::fail('Expected RecipeNotFound.');
            } catch (RecipeNotFound) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function myRecipes(string $actor): MyRecipesView
    {
        return (new GetMyRecipesHandler($this->recipes, $this->lists, $this->directory))(new GetMyRecipesQuery($actor));
    }

    private function getRecipe(string $actor, string $recipeId): RecipeView
    {
        return (new GetRecipeHandler($this->updater, $this->access, $this->catalog, $this->directory))(new GetRecipeQuery($actor, $recipeId));
    }
}
