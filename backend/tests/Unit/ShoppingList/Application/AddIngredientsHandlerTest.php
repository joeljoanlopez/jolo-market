<?php

declare(strict_types=1);

namespace App\Tests\Unit\ShoppingList\Application;

use App\ShoppingList\Application\EditItems\AddIngredientsCommand;
use App\ShoppingList\Application\EditItems\AddIngredientsHandler;
use App\ShoppingList\Application\EditItems\AddIngredientsResult;
use App\ShoppingList\Application\EditItems\IngredientToAdd;
use App\ShoppingList\Application\EditItems\UpdateItemCommand;
use App\ShoppingList\Application\EditItems\UpdateItemHandler;
use App\ShoppingList\Domain\Model\FreeTextItem;
use App\ShoppingList\Domain\Model\ListItem;
use App\ShoppingList\Domain\Model\ProductItem;
use App\ShoppingList\Domain\Model\ShoppingListNotFound;
use PHPUnit\Framework\Attributes\Test;

final class AddIngredientsHandlerTest extends ShoppingListHandlersTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->catalog->add(self::MILK, 'Leche entera', 125);
        $this->catalog->add(self::WATER, 'Agua', 50);
        $this->catalog->add(self::GONE, 'Leche desnatada', 99, available: false);
    }

    #[Test]
    public function missing_ingredients_are_added_at_the_end_with_their_quantities_in_one_change(): void
    {
        $listId = $this->sharedList();
        $this->addText($listId, 'pan');
        $saves = $this->lists->saves();

        $result = $this->addIngredients($listId, self::JOAN, [IngredientToAdd::text(' sal ', 2), IngredientToAdd::product(self::MILK, 3)]);

        self::assertEquals(new AddIngredientsResult(2, 0, 0), $result);
        self::assertSame([['text', 'pan', 1], ['text', 'sal', 2], ['product', self::MILK, 3]], $this->contents($listId));
        self::assertSame($saves + 1, $this->lists->saves());
    }

    #[Test]
    public function an_ingredient_with_an_equal_unchecked_item_is_skipped(): void
    {
        $listId = $this->createList();
        $this->addText($listId, 'Sal');
        $this->addProduct($listId, self::MILK, quantity: 1);

        $result = $this->addIngredients($listId, self::MARIA, [
            IngredientToAdd::text('  sAL ', 2),
            IngredientToAdd::product(self::MILK, 3),
            IngredientToAdd::product(self::WATER, 1),
        ]);

        self::assertEquals(new AddIngredientsResult(1, 2, 0), $result);
        // The repeated product is not merged into the existing quantity (PD-135).
        self::assertSame([['text', 'Sal', 1], ['product', self::MILK, 1], ['product', self::WATER, 1]], $this->contents($listId));
    }

    #[Test]
    public function a_checked_equal_item_does_not_count_as_present(): void
    {
        $listId = $this->createList();
        $salt = $this->addText($listId, 'sal');
        $milk = $this->addProduct($listId, self::MILK);
        $this->check($listId, $salt);
        $this->check($listId, $milk);

        $result = $this->addIngredients($listId, self::MARIA, [IngredientToAdd::text('sal', 1), IngredientToAdd::product(self::MILK, 2)]);

        self::assertEquals(new AddIngredientsResult(2, 0, 0), $result);
        self::assertCount(4, $this->list($listId)->items());
    }

    #[Test]
    public function an_unavailable_or_unknown_product_is_skipped(): void
    {
        $listId = $this->createList();

        $result = $this->addIngredients($listId, self::MARIA, [
            IngredientToAdd::product(self::GONE, 1),
            IngredientToAdd::product(self::BREAD, 1),
        ]);

        self::assertEquals(new AddIngredientsResult(0, 0, 2), $result);
        self::assertSame([], $this->list($listId)->items());
    }

    #[Test]
    public function adding_the_same_ingredients_twice_adds_nothing_the_second_time(): void
    {
        $listId = $this->createList();
        $ingredients = [IngredientToAdd::text('sal', 1), IngredientToAdd::product(self::MILK, 2)];
        $this->addIngredients($listId, self::MARIA, $ingredients);
        $version = $this->list($listId)->version();

        $result = $this->addIngredients($listId, self::MARIA, $ingredients);

        self::assertEquals(new AddIngredientsResult(0, 2, 0), $result);
        self::assertSame($version, $this->list($listId)->version());
    }

    #[Test]
    public function a_concurrent_save_runs_the_whole_batch_again_on_the_fresh_list(): void
    {
        $listId = $this->createList();
        $this->lists->beforeNextSaves(function () use ($listId): void {
            $this->addText($listId, 'sal', quantity: 5);
        });

        $result = $this->addIngredients($listId, self::MARIA, [IngredientToAdd::text('sal', 1), IngredientToAdd::text('ajo', 1)]);

        self::assertEquals(new AddIngredientsResult(1, 1, 0), $result);
        self::assertSame([['text', 'sal', 5], ['text', 'ajo', 1]], $this->contents($listId));
    }

    #[Test]
    public function someone_who_is_not_owner_or_member_gets_not_found(): void
    {
        $listId = $this->sharedList();

        $this->expectException(ShoppingListNotFound::class);
        $this->addIngredients($listId, self::PEDRO, []);
    }

    #[Test]
    public function an_unknown_list_is_not_found(): void
    {
        $this->expectException(ShoppingListNotFound::class);
        $this->addIngredients(self::UNKNOWN_LIST, self::MARIA, [IngredientToAdd::text('sal', 1)]);
    }

    /**
     * @param list<IngredientToAdd> $ingredients
     */
    private function addIngredients(string $listId, string $actor, array $ingredients): AddIngredientsResult
    {
        $handler = new AddIngredientsHandler($this->updater, $this->catalog, $this->ids, $this->clock);

        return $handler(new AddIngredientsCommand($actor, $listId, $ingredients));
    }

    private function check(string $listId, string $itemId): void
    {
        (new UpdateItemHandler($this->updater, $this->clock))(new UpdateItemCommand(self::MARIA, $listId, $itemId, checked: true));
    }

    /**
     * @return list<array{string, string, int}>
     */
    private function contents(string $listId): array
    {
        return array_map(static function (ListItem $item): array {
            $content = $item->content();

            return $content instanceof ProductItem
                ? ['product', $content->productId->value(), $item->quantity()->value()]
                : ['text', $content instanceof FreeTextItem ? $content->text->value() : '', $item->quantity()->value()];
        }, $this->list($listId)->items());
    }
}
