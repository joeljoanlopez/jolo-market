<?php

declare(strict_types=1);

namespace App\Tests\Unit\Recipes\Application;

use App\Recipes\Application\CreateRecipe\CreateRecipeCommand;
use App\Recipes\Application\CreateRecipe\CreateRecipeHandler;
use App\Recipes\Application\EditIngredients\AddIngredientCommand;
use App\Recipes\Application\EditIngredients\AddIngredientHandler;
use App\Recipes\Application\JoinRecipe\JoinRecipeCommand;
use App\Recipes\Application\JoinRecipe\JoinRecipeHandler;
use App\Recipes\Application\LinkLists\LinkRecipeToListCommand;
use App\Recipes\Application\LinkLists\LinkRecipeToListHandler;
use App\Recipes\Application\RecipeAccess;
use App\Recipes\Application\RecipeUpdater;
use App\Recipes\Domain\Model\Recipe;
use App\Recipes\Domain\ValueObject\RecipeId;
use App\Tests\Support\FixedClock;
use App\Tests\Support\Recipes\InMemoryRecipeProductCatalog;
use App\Tests\Support\Recipes\InMemoryRecipeRepository;
use App\Tests\Support\Recipes\InMemoryRecipeUserDirectory;
use App\Tests\Support\Recipes\InMemoryShoppingLists;
use App\Tests\Support\Recipes\SequentialShareTokenGenerator;
use App\Tests\Support\SequentialIdGenerator;
use PHPUnit\Framework\TestCase;

abstract class RecipeHandlersTestCase extends TestCase
{
    protected const string MARIA = '0192f3a4-7b1c-7d2e-8f30-000000000001';
    protected const string JOAN = '0192f3a4-7b1c-7d2e-8f30-000000000002';
    protected const string PEDRO = '0192f3a4-7b1c-7d2e-8f30-000000000003';
    protected const string LAIA = '0192f3a4-7b1c-7d2e-8f30-000000000004';
    protected const string UNKNOWN_RECIPE = '0193ffff-0000-7000-8000-000000000099';
    protected const string WEEKLY = '0193aaaa-0000-7000-8000-000000000001';
    protected const string PARTY = '0193aaaa-0000-7000-8000-000000000002';
    protected const string LENTILS = '0191bbbb-0000-7000-8000-000000000001';
    protected const string CHORIZO = '0191bbbb-0000-7000-8000-000000000002';
    protected const string GONE = '0191bbbb-0000-7000-8000-000000000003';

    protected InMemoryRecipeRepository $recipes;
    protected InMemoryShoppingLists $lists;
    protected InMemoryRecipeProductCatalog $catalog;
    protected InMemoryRecipeUserDirectory $directory;
    protected SequentialIdGenerator $ids;
    protected SequentialShareTokenGenerator $tokens;
    protected FixedClock $clock;
    protected RecipeUpdater $updater;
    protected RecipeAccess $access;

    protected function setUp(): void
    {
        $this->recipes = new InMemoryRecipeRepository();
        $this->lists = new InMemoryShoppingLists();
        $this->catalog = new InMemoryRecipeProductCatalog();
        $this->directory = new InMemoryRecipeUserDirectory([self::MARIA => 'maria', self::JOAN => 'joan', self::PEDRO => 'pedro', self::LAIA => 'laia']);
        $this->ids = new SequentialIdGenerator();
        $this->tokens = new SequentialShareTokenGenerator();
        $this->clock = FixedClock::at('2026-12-04 10:00:00');
        $this->updater = new RecipeUpdater($this->recipes);
        $this->access = new RecipeAccess($this->lists);

        // Maria owns "Compra semanal", which Pedro joined; Joan owns "Fiesta".
        $this->lists->add(self::WEEKLY, 'Compra semanal', self::MARIA, self::PEDRO);
        $this->lists->add(self::PARTY, 'Fiesta', self::JOAN);
        $this->catalog->add(self::LENTILS, 'Lentejas pardinas', 189);
        $this->catalog->add(self::CHORIZO, 'Chorizo', 250, brand: 'Hacendado');
        $this->catalog->add(self::GONE, 'Garbanzos', 99, available: false);
    }

    protected function createRecipe(string $owner = self::MARIA, string $name = 'Lentejas'): string
    {
        return (new CreateRecipeHandler($this->recipes, $this->tokens, $this->ids, $this->clock))(new CreateRecipeCommand($owner, $name));
    }

    protected function joinRecipe(string $userId, string $recipeId): string
    {
        return (new JoinRecipeHandler($this->updater, $this->recipes, $this->clock))(new JoinRecipeCommand($userId, $this->recipe($recipeId)->shareToken()->value()));
    }

    /**
     * A recipe owned by Maria that Joan follows by link.
     */
    protected function sharedRecipe(string $name = 'Lentejas'): string
    {
        $recipeId = $this->createRecipe(name: $name);
        $this->joinRecipe(self::JOAN, $recipeId);

        return $recipeId;
    }

    /**
     * A recipe owned by Maria, linked to her list "Compra semanal" (Pedro is a member).
     */
    protected function linkedRecipe(string $name = 'Lentejas'): string
    {
        $recipeId = $this->createRecipe(name: $name);
        $this->linkToList(self::MARIA, $recipeId, self::WEEKLY);

        return $recipeId;
    }

    protected function linkToList(string $actor, string $recipeId, string $listId): void
    {
        (new LinkRecipeToListHandler($this->updater, $this->lists, $this->clock))(new LinkRecipeToListCommand($actor, $recipeId, $listId));
    }

    protected function addText(string $recipeId, string $text, string $actor = self::MARIA, ?int $quantity = null): string
    {
        return $this->addIngredient()(new AddIngredientCommand($actor, $recipeId, 'text', text: $text, quantity: $quantity));
    }

    protected function addProduct(string $recipeId, string $productId, string $actor = self::MARIA, ?int $quantity = null): string
    {
        return $this->addIngredient()(new AddIngredientCommand($actor, $recipeId, 'product', productId: $productId, quantity: $quantity));
    }

    protected function addIngredient(): AddIngredientHandler
    {
        return new AddIngredientHandler($this->updater, $this->access, $this->catalog, $this->ids, $this->clock);
    }

    protected function recipe(string $recipeId): Recipe
    {
        return $this->recipes->findById(RecipeId::fromString($recipeId)) ?? self::fail('The recipe was not saved.');
    }
}
