<?php

declare(strict_types=1);

namespace App\Tests\Integration\Recipes\Infrastructure\Messenger;

use App\Recipes\Domain\Model\Recipe;
use App\Recipes\Domain\Port\RecipeRepository;
use App\Recipes\Domain\ValueObject\ListId;
use App\Recipes\Domain\ValueObject\RecipeId;
use App\Recipes\Domain\ValueObject\RecipeName;
use App\Recipes\Domain\ValueObject\ShareToken;
use App\Recipes\Infrastructure\Messenger\ShoppingListDeletedMessageHandler;
use App\Recipes\Infrastructure\Messenger\ShoppingListMemberLeftMessageHandler;
use App\Shared\Domain\ValueObject\UserId;
use App\ShoppingList\Application\ManageList\ShoppingListDeleted;
use App\ShoppingList\Application\ManageList\ShoppingListMemberLeft;
use App\ShoppingList\Application\ShoppingListEvents;
use App\Tests\Support\Recipes\SequentialShareTokenGenerator;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class ShoppingListEventsMessageHandlersTest extends KernelTestCase
{
    private const string RECIPE = '0193cccc-0000-7000-8000-000000000001';
    private const string LIST = '0193bbbb-0000-7000-8000-000000000001';
    private const string MARIA = '0192f3a4-7b1c-7d2e-8f30-000000000001';
    private const string PEDRO = '0192f3a4-7b1c-7d2e-8f30-000000000003';

    private RecipeRepository $recipes;

    protected function setUp(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement('DELETE FROM recipe');
        $recipes = self::getContainer()->get('test.recipes.repository');
        self::assertInstanceOf(RecipeRepository::class, $recipes);
        $this->recipes = $recipes;

        $recipe = Recipe::create(RecipeId::fromString(self::RECIPE), UserId::fromString(self::MARIA), RecipeName::fromString('Lentejas'), ShareToken::fromString(SequentialShareTokenGenerator::nth(1)), new \DateTimeImmutable());
        $recipe->linkToList(UserId::fromString(self::MARIA), ListId::fromString(self::LIST), new \DateTimeImmutable());
        $this->recipes->save($recipe);
    }

    #[Test]
    public function the_worker_unlinks_the_recipes_of_a_deleted_list(): void
    {
        $handler = self::getContainer()->get(ShoppingListDeletedMessageHandler::class);
        self::assertInstanceOf(ShoppingListDeletedMessageHandler::class, $handler);

        $handler(new ShoppingListDeleted(self::LIST));

        self::assertSame([], $this->recipe()->linkedListIds());
    }

    #[Test]
    public function the_worker_unlinks_the_recipes_of_a_member_who_left_the_list(): void
    {
        $handler = self::getContainer()->get(ShoppingListMemberLeftMessageHandler::class);
        self::assertInstanceOf(ShoppingListMemberLeftMessageHandler::class, $handler);

        $handler(new ShoppingListMemberLeft(self::LIST, self::PEDRO));
        self::assertCount(1, $this->recipe()->linkedListIds());

        $handler(new ShoppingListMemberLeft(self::LIST, self::MARIA));
        self::assertSame([], $this->recipe()->linkedListIds());
    }

    #[Test]
    public function a_member_leaving_is_published_on_the_worker_transport(): void
    {
        $events = self::getContainer()->get('test.shopping_list.events');
        self::assertInstanceOf(ShoppingListEvents::class, $events);

        $events->memberLeft(new ShoppingListMemberLeft(self::LIST, self::PEDRO));

        $transport = self::getContainer()->get('messenger.transport.receipts');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        self::assertEquals([new ShoppingListMemberLeft(self::LIST, self::PEDRO)], array_map(static fn ($envelope): object => $envelope->getMessage(), $transport->getSent()));
    }

    private function recipe(): Recipe
    {
        return $this->recipes->findById(RecipeId::fromString(self::RECIPE)) ?? self::fail('The recipe is gone.');
    }
}
