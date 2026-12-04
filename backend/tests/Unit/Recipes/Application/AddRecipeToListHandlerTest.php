<?php

declare(strict_types=1);

namespace App\Tests\Unit\Recipes\Application;

use App\Recipes\Application\AddedToList;
use App\Recipes\Application\AddRecipeToList\AddRecipeToListCommand;
use App\Recipes\Application\AddRecipeToList\AddRecipeToListHandler;
use App\Recipes\Application\RecipeListNotFound;
use App\Recipes\Domain\Model\RecipeNotFound;
use PHPUnit\Framework\Attributes\Test;

final class AddRecipeToListHandlerTest extends RecipeHandlersTestCase
{
    #[Test]
    public function it_adds_the_ingredients_to_the_chosen_list_and_a_second_time_adds_nothing(): void
    {
        $recipeId = $this->createRecipe();
        $this->addText($recipeId, 'Sal');
        $this->addProduct($recipeId, self::LENTILS, quantity: 2);
        $version = $this->recipe($recipeId)->version();

        self::assertEquals(new AddedToList(2, 0, 0), $this->addToList(self::MARIA, $recipeId, self::WEEKLY));
        self::assertEquals(new AddedToList(0, 2, 0), $this->addToList(self::MARIA, $recipeId, self::WEEKLY));

        self::assertSame(['text:sal', 'product:'.self::LENTILS], $this->lists->itemsOf(self::WEEKLY));
        self::assertSame($version, $this->recipe($recipeId)->version());
    }

    #[Test]
    public function an_unavailable_product_is_skipped(): void
    {
        $recipeId = $this->createRecipe();
        $this->addProduct($recipeId, self::LENTILS);
        $this->lists->markUnavailable(self::LENTILS);

        self::assertEquals(new AddedToList(0, 0, 1), $this->addToList(self::MARIA, $recipeId, self::WEEKLY));
    }

    #[Test]
    public function recipients_and_list_members_add_it_to_their_own_lists(): void
    {
        $recipeId = $this->sharedRecipe();
        $this->linkToList(self::MARIA, $recipeId, self::WEEKLY);
        $this->addText($recipeId, 'sal');

        self::assertEquals(new AddedToList(1, 0, 0), $this->addToList(self::JOAN, $recipeId, self::PARTY));
        self::assertEquals(new AddedToList(1, 0, 0), $this->addToList(self::PEDRO, $recipeId, self::WEEKLY));
    }

    #[Test]
    public function a_list_the_actor_cannot_use_is_not_found(): void
    {
        $recipeId = $this->sharedRecipe();

        foreach ([self::WEEKLY, '0193aaaa-0000-7000-8000-000000000099', 'bad-id'] as $listId) {
            try {
                $this->addToList(self::JOAN, $recipeId, $listId);
                self::fail('Expected RecipeListNotFound.');
            } catch (RecipeListNotFound) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function a_stranger_to_the_recipe_gets_not_found(): void
    {
        $recipeId = $this->createRecipe();

        $this->expectException(RecipeNotFound::class);
        $this->addToList(self::JOAN, $recipeId, self::PARTY);
    }

    private function addToList(string $actor, string $recipeId, string $listId): AddedToList
    {
        return (new AddRecipeToListHandler($this->updater, $this->access, $this->lists))(new AddRecipeToListCommand($actor, $recipeId, $listId));
    }
}
