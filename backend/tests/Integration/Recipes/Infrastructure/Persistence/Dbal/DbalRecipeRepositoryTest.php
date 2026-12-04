<?php

declare(strict_types=1);

namespace App\Tests\Integration\Recipes\Infrastructure\Persistence\Dbal;

use App\Recipes\Domain\Model\FreeTextIngredient;
use App\Recipes\Domain\Model\Ingredient;
use App\Recipes\Domain\Model\ProductIngredient;
use App\Recipes\Domain\Model\Recipe;
use App\Recipes\Domain\Model\Recipient;
use App\Recipes\Domain\Port\RecipeChangedConcurrently;
use App\Recipes\Domain\ValueObject\IngredientId;
use App\Recipes\Domain\ValueObject\IngredientQuantity;
use App\Recipes\Domain\ValueObject\IngredientText;
use App\Recipes\Domain\ValueObject\ListId;
use App\Recipes\Domain\ValueObject\ProductId;
use App\Recipes\Domain\ValueObject\RecipeId;
use App\Recipes\Domain\ValueObject\RecipeName;
use App\Recipes\Domain\ValueObject\ShareToken;
use App\Recipes\Infrastructure\Persistence\Dbal\DbalRecipeRepository;
use App\Shared\Domain\ValueObject\UserId;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalRecipeRepositoryTest extends KernelTestCase
{
    private const string RECIPE = '0193cccc-0000-7000-8000-000000000001';
    private const string OTHER_RECIPE = '0193cccc-0000-7000-8000-000000000002';
    private const string MARIA = '0192f3a4-7b1c-7d2e-8f30-000000000001';
    private const string JOAN = '0192f3a4-7b1c-7d2e-8f30-000000000002';
    private const string PEDRO = '0192f3a4-7b1c-7d2e-8f30-000000000003';
    private const string LENTILS = '0191bbbb-0000-7000-8000-000000000001';
    private const string WEEKLY = '0193aaaa-0000-7000-8000-000000000001';
    private const string PARTY = '0193aaaa-0000-7000-8000-000000000002';
    private const string OTHER_LIST = '0193aaaa-0000-7000-8000-000000000003';
    private const string TOKEN = 'kq3-Zx9_vQm3kT8wLr2Nf6Yb1Hc4Pj7Sd0Ga5Ue8Wq2';
    private const string OTHER_TOKEN = 'Zx9vQm3kT8wLr2Nf6Yb1Hc4Pj7Sd0Ga5Ue8Wq2Ki3Mo';

    private Connection $connection;
    private DbalRecipeRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->executeStatement('DELETE FROM recipe');
        $this->repository = new DbalRecipeRepository($this->connection);
    }

    #[Test]
    public function it_is_the_repository_the_application_gets(): void
    {
        self::assertInstanceOf(DbalRecipeRepository::class, self::getContainer()->get('test.recipes.repository'));
    }

    #[Test]
    public function it_saves_and_reloads_the_whole_recipe_with_recipients_ingredients_and_lists_in_order(): void
    {
        $recipe = $this->newRecipe();
        $recipe->join(self::user(self::JOAN), self::at('11:00:00.123456'));
        $recipe->join(self::user(self::PEDRO), self::at('11:30'));
        $recipe->addFreeTextIngredient(self::ingredient(1), IngredientText::fromString('sal de ñandú'), IngredientQuantity::of(2), self::at('12:00'));
        $recipe->addProductIngredient(self::ingredient(2), ProductId::fromString(self::LENTILS), IngredientQuantity::of(99), self::at('12:00'));
        $recipe->addFreeTextIngredient(self::ingredient(3), IngredientText::fromString('ajo'), IngredientQuantity::default(), self::at('12:00'));
        $recipe->linkToList(self::user(self::MARIA), ListId::fromString(self::PARTY), self::at('12:30'));
        $recipe->linkToList(self::user(self::MARIA), ListId::fromString(self::WEEKLY), self::at('12:30'));

        $this->repository->save($recipe);
        $loaded = $this->find(self::RECIPE);

        self::assertSame(self::RECIPE, $loaded->id()->value());
        self::assertTrue($loaded->isOwnedBy(self::user(self::MARIA)));
        self::assertSame('Lentejas', $loaded->name()->value());
        self::assertSame(self::TOKEN, $loaded->shareToken()->value());
        self::assertEquals([new Recipient(self::user(self::JOAN), self::at('11:00:00.123456')), new Recipient(self::user(self::PEDRO), self::at('11:30'))], $loaded->recipients());
        self::assertEquals([
            Ingredient::of(self::ingredient(1), new FreeTextIngredient(IngredientText::fromString('sal de ñandú')), IngredientQuantity::of(2)),
            Ingredient::of(self::ingredient(2), new ProductIngredient(ProductId::fromString(self::LENTILS)), IngredientQuantity::of(99)),
            Ingredient::of(self::ingredient(3), new FreeTextIngredient(IngredientText::fromString('ajo')), IngredientQuantity::default()),
        ], $loaded->ingredients());
        self::assertEquals([ListId::fromString(self::PARTY), ListId::fromString(self::WEEKLY)], $loaded->linkedListIds());
        self::assertEquals(self::at('10:00'), $loaded->createdAt());
        self::assertEquals(self::at('12:30'), $loaded->updatedAt());
        self::assertSame($recipe->version(), $loaded->version());
        self::assertFalse($loaded->hasUnsavedChanges());
    }

    #[Test]
    public function it_saves_the_changes_of_a_loaded_recipe(): void
    {
        $recipe = $this->newRecipe();
        $recipe->join(self::user(self::JOAN), self::at('11:00'));
        $recipe->addFreeTextIngredient(self::ingredient(1), IngredientText::fromString('sal'), IngredientQuantity::of(1), self::at('11:00'));
        $recipe->linkToList(self::user(self::MARIA), ListId::fromString(self::WEEKLY), self::at('11:00'));
        $this->repository->save($recipe);

        $loaded = $this->find(self::RECIPE);
        $loaded->rename(RecipeName::fromString('Lentejas estofadas'), self::at('12:00'));
        $loaded->leave(self::user(self::JOAN), self::at('12:00'));
        $loaded->removeIngredient(self::ingredient(1), self::at('12:00'));
        $loaded->addProductIngredient(self::ingredient(2), ProductId::fromString(self::LENTILS), IngredientQuantity::of(3), self::at('12:00'));
        $loaded->unlinkFromList(self::user(self::MARIA), ListId::fromString(self::WEEKLY), self::at('12:00'));
        $loaded->regenerateShareToken(self::user(self::MARIA), ShareToken::fromString(self::OTHER_TOKEN), self::at('12:00'));
        $this->repository->save($loaded);

        $reloaded = $this->find(self::RECIPE);
        self::assertSame('Lentejas estofadas', $reloaded->name()->value());
        self::assertSame([], $reloaded->recipients());
        self::assertCount(1, $reloaded->ingredients());
        self::assertSame([], $reloaded->linkedListIds());
        self::assertSame(self::OTHER_TOKEN, $reloaded->shareToken()->value());
        self::assertSame($loaded->version(), $reloaded->version());
    }

    #[Test]
    public function saving_a_copy_loaded_before_someone_else_saved_fails_and_changes_nothing(): void
    {
        $this->repository->save($this->newRecipe());
        $first = $this->find(self::RECIPE);
        $second = $this->find(self::RECIPE);
        $first->rename(RecipeName::fromString('Primera'), self::at('11:00'));
        $this->repository->save($first);

        $second->rename(RecipeName::fromString('Segunda'), self::at('11:00'));
        try {
            $this->repository->save($second);
            self::fail('Expected RecipeChangedConcurrently.');
        } catch (RecipeChangedConcurrently) {
            self::assertSame('Primera', $this->find(self::RECIPE)->name()->value());
        }
    }

    #[Test]
    public function saving_a_recipe_someone_else_deleted_fails(): void
    {
        $this->repository->save($this->newRecipe());
        $loaded = $this->find(self::RECIPE);
        $this->repository->remove($loaded);

        $loaded->rename(RecipeName::fromString('Otra'), self::at('11:00'));
        $this->expectException(RecipeChangedConcurrently::class);
        $this->repository->save($loaded);
    }

    #[Test]
    public function it_removes_a_recipe_with_its_recipients_ingredients_and_links(): void
    {
        $recipe = $this->newRecipe();
        $recipe->join(self::user(self::JOAN), self::at('11:00'));
        $recipe->addFreeTextIngredient(self::ingredient(1), IngredientText::fromString('sal'), IngredientQuantity::of(1), self::at('11:00'));
        $recipe->linkToList(self::user(self::MARIA), ListId::fromString(self::WEEKLY), self::at('11:00'));
        $this->repository->save($recipe);

        $this->repository->remove($recipe);

        self::assertNull($this->repository->findById(RecipeId::fromString(self::RECIPE)));
        foreach (['recipe_recipient', 'recipe_ingredient', 'recipe_list'] as $table) {
            self::assertEquals(0, $this->connection->fetchOne('SELECT COUNT(*) FROM '.$table));
        }
    }

    #[Test]
    public function it_finds_a_recipe_by_its_exact_share_token_only(): void
    {
        $this->repository->save($this->newRecipe());

        self::assertSame(self::RECIPE, $this->repository->findByShareToken(ShareToken::fromString(self::TOKEN))?->id()->value());
        self::assertNull($this->repository->findByShareToken(ShareToken::fromString(strtoupper(self::TOKEN))));
        self::assertNull($this->repository->findByShareToken(ShareToken::fromString(self::OTHER_TOKEN)));
    }

    #[Test]
    public function it_finds_the_recipes_a_user_owns_or_follows(): void
    {
        $maria = $this->newRecipe();
        $maria->join(self::user(self::JOAN), self::at('11:00'));
        $this->repository->save($maria);
        $joan = Recipe::create(RecipeId::fromString(self::OTHER_RECIPE), self::user(self::JOAN), RecipeName::fromString('Paella'), ShareToken::fromString(self::OTHER_TOKEN), self::at('10:00'));
        $this->repository->save($joan);

        self::assertSame([self::RECIPE], $this->idsOf($this->repository->findByUser(self::user(self::MARIA))));
        self::assertSame([self::RECIPE, self::OTHER_RECIPE], $this->idsOf($this->repository->findByUser(self::user(self::JOAN))));
        self::assertSame([], $this->repository->findByUser(self::user(self::PEDRO)));
    }

    #[Test]
    public function it_finds_the_recipes_linked_to_any_of_some_lists_once(): void
    {
        $maria = $this->newRecipe();
        $maria->linkToList(self::user(self::MARIA), ListId::fromString(self::WEEKLY), self::at('11:00'));
        $maria->linkToList(self::user(self::MARIA), ListId::fromString(self::PARTY), self::at('11:00'));
        $this->repository->save($maria);
        $joan = Recipe::create(RecipeId::fromString(self::OTHER_RECIPE), self::user(self::JOAN), RecipeName::fromString('Paella'), ShareToken::fromString(self::OTHER_TOKEN), self::at('10:00'));
        $joan->linkToList(self::user(self::JOAN), ListId::fromString(self::OTHER_LIST), self::at('11:00'));
        $this->repository->save($joan);

        self::assertSame([self::RECIPE], $this->idsOf($this->repository->findLinkedToLists([ListId::fromString(self::WEEKLY), ListId::fromString(self::PARTY)])));
        self::assertSame([self::RECIPE, self::OTHER_RECIPE], $this->idsOf($this->repository->findLinkedToLists([ListId::fromString(self::PARTY), ListId::fromString(self::OTHER_LIST)])));
        self::assertSame([], $this->repository->findLinkedToLists([]));
    }

    private function newRecipe(): Recipe
    {
        return Recipe::create(RecipeId::fromString(self::RECIPE), self::user(self::MARIA), RecipeName::fromString('Lentejas'), ShareToken::fromString(self::TOKEN), self::at('10:00'));
    }

    private function find(string $id): Recipe
    {
        return $this->repository->findById(RecipeId::fromString($id)) ?? self::fail('The recipe was not found.');
    }

    /**
     * @param list<Recipe> $recipes
     *
     * @return list<string> sorted
     */
    private function idsOf(array $recipes): array
    {
        $ids = array_map(static fn (Recipe $recipe): string => $recipe->id()->value(), $recipes);
        sort($ids);

        return $ids;
    }

    private static function ingredient(int $n): IngredientId
    {
        return IngredientId::fromString(\sprintf('0194dddd-0000-7000-8000-%012d', $n));
    }

    private static function user(string $id): UserId
    {
        return UserId::fromString($id);
    }

    private static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-04 '.$time, new \DateTimeZone('UTC'));
    }
}
