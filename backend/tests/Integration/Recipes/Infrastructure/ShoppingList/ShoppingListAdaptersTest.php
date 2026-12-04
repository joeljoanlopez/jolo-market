<?php

declare(strict_types=1);

namespace App\Tests\Integration\Recipes\Infrastructure\ShoppingList;

use App\Recipes\Application\AddedToList;
use App\Recipes\Application\RecipeListNotFound;
use App\Recipes\Application\UserList;
use App\Recipes\Domain\Model\FreeTextIngredient;
use App\Recipes\Domain\Model\Ingredient;
use App\Recipes\Domain\Model\ProductIngredient;
use App\Recipes\Domain\ValueObject\IngredientId;
use App\Recipes\Domain\ValueObject\IngredientQuantity;
use App\Recipes\Domain\ValueObject\IngredientText;
use App\Recipes\Domain\ValueObject\ListId;
use App\Recipes\Domain\ValueObject\ProductId;
use App\Recipes\Infrastructure\ShoppingList\ShoppingListListItems;
use App\Recipes\Infrastructure\ShoppingList\ShoppingListUserLists;
use App\Shared\Domain\ValueObject\UserId;
use App\ShoppingList\Application\CheckListAccess\CheckListAccessHandler;
use App\ShoppingList\Application\EditItems\AddIngredientsHandler;
use App\ShoppingList\Application\GetMyLists\GetMyListsHandler;
use App\ShoppingList\Application\ListUpdater;
use App\ShoppingList\Domain\Model\FreeTextItem;
use App\ShoppingList\Domain\Model\ProductItem;
use App\ShoppingList\Domain\Model\ShoppingList;
use App\ShoppingList\Domain\ValueObject\ListName;
use App\ShoppingList\Domain\ValueObject\ShareToken;
use App\ShoppingList\Domain\ValueObject\ShoppingListId;
use App\Tests\Support\FixedClock;
use App\Tests\Support\SequentialIdGenerator;
use App\Tests\Support\ShoppingList\InMemoryProductCatalog;
use App\Tests\Support\ShoppingList\InMemoryShoppingListRepository;
use App\Tests\Support\ShoppingList\InMemoryUserDirectory;
use App\Tests\Support\ShoppingList\SequentialShareTokenGenerator;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ShoppingListAdaptersTest extends KernelTestCase
{
    private const string WEEKLY = '0193bbbb-0000-7000-8000-000000000001';
    private const string PARTY = '0193bbbb-0000-7000-8000-000000000002';
    private const string MARIA = '0192f3a4-7b1c-7d2e-8f30-000000000001';
    private const string PEDRO = '0192f3a4-7b1c-7d2e-8f30-000000000003';
    private const string MILK = '0191bbbb-0000-7000-8000-000000000001';
    private const string GONE = '0191bbbb-0000-7000-8000-000000000002';

    private InMemoryShoppingListRepository $lists;

    protected function setUp(): void
    {
        $this->lists = new InMemoryShoppingListRepository();
        $this->lists->save(ShoppingList::create(ShoppingListId::fromString(self::WEEKLY), UserId::fromString(self::MARIA), ListName::fromString('Compra semanal'), ShareToken::fromString(SequentialShareTokenGenerator::nth(1)), new \DateTimeImmutable()));
        $this->lists->save(ShoppingList::create(ShoppingListId::fromString(self::PARTY), UserId::fromString(self::PEDRO), ListName::fromString('Fiesta'), ShareToken::fromString(SequentialShareTokenGenerator::nth(2)), new \DateTimeImmutable()));
    }

    #[Test]
    public function it_reads_the_lists_of_a_user_and_their_access_through_the_shopping_list_query_api(): void
    {
        $userLists = new ShoppingListUserLists(
            new GetMyListsHandler($this->lists, new InMemoryUserDirectory([])),
            new CheckListAccessHandler(new ListUpdater($this->lists)),
        );

        self::assertEquals([new UserList(self::WEEKLY, 'Compra semanal')], $userLists->listsOf(UserId::fromString(self::MARIA)));
        self::assertTrue($userLists->canAccess(UserId::fromString(self::MARIA), ListId::fromString(self::WEEKLY)));
        self::assertFalse($userLists->canAccess(UserId::fromString(self::MARIA), ListId::fromString(self::PARTY)));
        self::assertFalse($userLists->canAccess(UserId::fromString(self::MARIA), ListId::fromString('0193bbbb-0000-7000-8000-000000000099')));
    }

    #[Test]
    public function it_adds_the_ingredients_through_the_shopping_list_query_api_and_answers_its_own_not_found(): void
    {
        $catalog = new InMemoryProductCatalog();
        $catalog->add(self::MILK, 'Leche', 125);
        $catalog->add(self::GONE, 'Leche desnatada', 99, available: false);
        $items = new ShoppingListListItems(new AddIngredientsHandler(new ListUpdater($this->lists), $catalog, new SequentialIdGenerator(), FixedClock::at('2026-12-04 10:00:00')));
        $ingredients = [
            Ingredient::of(IngredientId::fromString('0194dddd-0000-7000-8000-000000000001'), new FreeTextIngredient(IngredientText::fromString('sal')), IngredientQuantity::of(2)),
            Ingredient::of(IngredientId::fromString('0194dddd-0000-7000-8000-000000000002'), new ProductIngredient(ProductId::fromString(self::MILK)), IngredientQuantity::of(3)),
            Ingredient::of(IngredientId::fromString('0194dddd-0000-7000-8000-000000000003'), new ProductIngredient(ProductId::fromString(self::GONE)), IngredientQuantity::of(1)),
        ];

        self::assertEquals(new AddedToList(2, 0, 1), $items->addIngredients(UserId::fromString(self::MARIA), ListId::fromString(self::WEEKLY), $ingredients));

        $list = $this->lists->findById(ShoppingListId::fromString(self::WEEKLY)) ?? self::fail('The list is gone.');
        self::assertInstanceOf(FreeTextItem::class, $list->items()[0]->content());
        self::assertSame(2, $list->items()[0]->quantity()->value());
        self::assertInstanceOf(ProductItem::class, $list->items()[1]->content());
        self::assertSame(3, $list->items()[1]->quantity()->value());

        $this->expectException(RecipeListNotFound::class);
        $items->addIngredients(UserId::fromString(self::MARIA), ListId::fromString(self::PARTY), $ingredients);
    }

    #[Test]
    public function they_are_the_adapters_the_application_gets(): void
    {
        self::assertInstanceOf(ShoppingListUserLists::class, self::getContainer()->get('test.recipes.user_lists'));
        self::assertInstanceOf(ShoppingListListItems::class, self::getContainer()->get('test.recipes.list_items'));
    }
}
