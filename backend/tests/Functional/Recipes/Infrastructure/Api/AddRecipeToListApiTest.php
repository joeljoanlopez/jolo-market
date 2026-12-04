<?php

declare(strict_types=1);

namespace App\Tests\Functional\Recipes\Infrastructure\Api;

use App\ShoppingList\Domain\Model\FreeTextItem;
use App\ShoppingList\Domain\Model\ListItem;
use App\ShoppingList\Domain\Model\ProductItem;
use PHPUnit\Framework\Attributes\Test;

final class AddRecipeToListApiTest extends RecipesApiTestCase
{
    #[Test]
    public function it_adds_the_ingredients_to_the_chosen_list_and_a_second_time_adds_nothing(): void
    {
        $this->storeLists();
        $lentils = $this->seedProduct(1, 'Lentejas', 189);
        $gone = $this->seedProduct(2, 'Garbanzos', 99);
        $this->actAs('maria');
        $recipeId = $this->createRecipe();
        $this->send('POST', '/api/recipes/'.$recipeId.'/ingredients', ['type' => 'text', 'text' => 'sal', 'quantity' => 2]);
        $this->send('POST', '/api/recipes/'.$recipeId.'/ingredients', ['type' => 'product', 'productId' => $lentils, 'quantity' => 3]);
        $this->send('POST', '/api/recipes/'.$recipeId.'/ingredients', ['type' => 'product', 'productId' => $gone]);
        $this->markUnavailable($gone);

        $this->send('POST', '/api/recipes/'.$recipeId.'/add-to-list', ['listId' => self::WEEKLY]);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['added' => 2, 'alreadyInList' => 0, 'unavailable' => 1], $this->json());

        $this->send('POST', '/api/recipes/'.$recipeId.'/add-to-list', ['listId' => self::WEEKLY]);
        self::assertSame(['added' => 0, 'alreadyInList' => 2, 'unavailable' => 1], $this->json());

        $items = $this->storedList(self::WEEKLY)->items();
        self::assertSame([2, 3], array_map(static fn (ListItem $item): int => $item->quantity()->value(), $items));
        self::assertInstanceOf(FreeTextItem::class, $items[0]->content());
        self::assertInstanceOf(ProductItem::class, $items[1]->content());
    }

    #[Test]
    public function a_list_the_user_cannot_use_or_a_stranger_to_the_recipe_is_not_found(): void
    {
        $this->storeLists();
        $this->actAs('maria');
        $recipeId = $this->createRecipe();

        foreach ([self::PARTY, self::UNKNOWN, 'bad-id'] as $listId) {
            $this->send('POST', '/api/recipes/'.$recipeId.'/add-to-list', ['listId' => $listId]);
            $this->assertProblem(404);
        }
        $this->send('POST', '/api/recipes/'.$recipeId.'/add-to-list', []);
        $this->assertProblem(422);

        $this->actAs('joan');
        $this->send('POST', '/api/recipes/'.$recipeId.'/add-to-list', ['listId' => self::PARTY]);
        $this->assertProblem(404);
    }
}
