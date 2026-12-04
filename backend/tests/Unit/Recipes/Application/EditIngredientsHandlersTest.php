<?php

declare(strict_types=1);

namespace App\Tests\Unit\Recipes\Application;

use App\Recipes\Application\EditIngredients\AddIngredientCommand;
use App\Recipes\Application\EditIngredients\InvalidIngredientType;
use App\Recipes\Application\EditIngredients\ProductNotAvailable;
use App\Recipes\Application\EditIngredients\RemoveIngredientCommand;
use App\Recipes\Application\EditIngredients\RemoveIngredientHandler;
use App\Recipes\Application\EditIngredients\UpdateIngredientCommand;
use App\Recipes\Application\EditIngredients\UpdateIngredientHandler;
use App\Recipes\Domain\Model\FreeTextIngredient;
use App\Recipes\Domain\Model\IngredientNotFound;
use App\Recipes\Domain\Model\ProductIngredient;
use App\Recipes\Domain\Model\RecipeNotFound;
use App\Recipes\Domain\Model\TooManyIngredients;
use App\Recipes\Domain\ValueObject\IngredientText;
use App\Recipes\Domain\ValueObject\InvalidIngredientQuantity;
use App\Recipes\Domain\ValueObject\InvalidIngredientText;
use App\Recipes\Domain\ValueObject\ProductId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class EditIngredientsHandlersTest extends RecipeHandlersTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function editors(): iterable
    {
        yield 'the owner' => [self::MARIA];
        yield 'a recipient' => [self::JOAN];
        yield 'a member of a linked list' => [self::PEDRO];
    }

    #[Test]
    #[DataProvider('editors')]
    public function the_owner_recipients_and_list_members_add_ingredients(string $actor): void
    {
        $recipeId = $this->sharedRecipe();
        $this->linkToList(self::MARIA, $recipeId, self::WEEKLY);

        $salt = $this->addText($recipeId, ' sal ', $actor);
        $lentils = $this->addProduct($recipeId, self::LENTILS, $actor, 2);

        $ingredients = $this->recipe($recipeId)->ingredients();
        self::assertSame($salt, $ingredients[0]->id()->value());
        self::assertEquals(new FreeTextIngredient(IngredientText::fromString('sal')), $ingredients[0]->content());
        self::assertSame(1, $ingredients[0]->quantity()->value());
        self::assertSame($lentils, $ingredients[1]->id()->value());
        self::assertEquals(new ProductIngredient(ProductId::fromString(self::LENTILS)), $ingredients[1]->content());
        self::assertSame(2, $ingredients[1]->quantity()->value());
    }

    #[Test]
    public function a_repeated_product_adds_to_its_quantity_and_above_99_is_refused(): void
    {
        $recipeId = $this->createRecipe();
        $lentils = $this->addProduct($recipeId, self::LENTILS, quantity: 50);

        self::assertSame($lentils, $this->addProduct($recipeId, self::LENTILS, quantity: 49));
        self::assertSame(99, $this->recipe($recipeId)->ingredients()[0]->quantity()->value());

        $this->expectException(InvalidIngredientQuantity::class);
        $this->addProduct($recipeId, self::LENTILS);
    }

    #[Test]
    public function only_a_product_the_catalog_offers_now_can_be_added(): void
    {
        $recipeId = $this->createRecipe();

        foreach ([self::GONE, '0191bbbb-0000-7000-8000-000000000099', 'bad-id', null] as $productId) {
            try {
                $this->addIngredient()(new AddIngredientCommand(self::MARIA, $recipeId, 'product', productId: $productId));
                self::fail('Expected ProductNotAvailable.');
            } catch (ProductNotAvailable) {
                $this->addToAssertionCount(1);
            }
        }
        self::assertSame([], $this->recipe($recipeId)->ingredients());
    }

    #[Test]
    public function a_free_text_ingredient_needs_a_valid_text(): void
    {
        $recipeId = $this->createRecipe();

        $this->expectException(InvalidIngredientText::class);
        $this->addText($recipeId, '   ');
    }

    #[Test]
    public function an_unknown_ingredient_type_is_refused(): void
    {
        $recipeId = $this->createRecipe();

        $this->expectException(InvalidIngredientType::class);
        $this->addIngredient()(new AddIngredientCommand(self::MARIA, $recipeId, 'photo'));
    }

    #[Test]
    public function the_51st_ingredient_is_refused(): void
    {
        $recipeId = $this->createRecipe();
        for ($i = 1; $i <= 50; ++$i) {
            $this->addText($recipeId, 'ingrediente '.$i);
        }

        $this->expectException(TooManyIngredients::class);
        $this->addText($recipeId, 'uno más');
    }

    #[Test]
    public function a_stranger_cannot_add_ingredients(): void
    {
        $recipeId = $this->sharedRecipe();

        $this->expectException(RecipeNotFound::class);
        $this->addText($recipeId, 'sal', self::LAIA);
    }

    #[Test]
    #[DataProvider('editors')]
    public function the_owner_recipients_and_list_members_change_quantities_and_remove_ingredients(string $actor): void
    {
        $recipeId = $this->linkedRecipe();
        $this->joinRecipe(self::JOAN, $recipeId);
        $salt = $this->addText($recipeId, 'sal');
        $garlic = $this->addText($recipeId, 'ajo');

        $this->updateQuantity($actor, $recipeId, $salt, 3);
        $this->remove($actor, $recipeId, $garlic);

        $ingredients = $this->recipe($recipeId)->ingredients();
        self::assertCount(1, $ingredients);
        self::assertSame(3, $ingredients[0]->quantity()->value());
    }

    #[Test]
    public function an_unavailable_product_stays_and_its_quantity_can_change(): void
    {
        $recipeId = $this->createRecipe();
        $lentils = $this->addProduct($recipeId, self::LENTILS);
        $this->catalog->add(self::LENTILS, 'Lentejas pardinas', 189, available: false);

        $this->updateQuantity(self::MARIA, $recipeId, $lentils, 4);

        self::assertSame(4, $this->recipe($recipeId)->ingredients()[0]->quantity()->value());
    }

    #[Test]
    public function a_quantity_out_of_range_is_refused(): void
    {
        $recipeId = $this->createRecipe();
        $salt = $this->addText($recipeId, 'sal');

        $this->expectException(InvalidIngredientQuantity::class);
        $this->updateQuantity(self::MARIA, $recipeId, $salt, 100);
    }

    #[Test]
    public function an_unknown_or_malformed_ingredient_is_not_found(): void
    {
        $recipeId = $this->createRecipe();

        foreach (['0194dddd-0000-7000-8000-000000000099', 'bad-id'] as $ingredientId) {
            try {
                $this->remove(self::MARIA, $recipeId, $ingredientId);
                self::fail('Expected IngredientNotFound.');
            } catch (IngredientNotFound) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function a_stranger_gets_the_recipe_not_found_before_the_ingredient(): void
    {
        $recipeId = $this->createRecipe();
        $salt = $this->addText($recipeId, 'sal');

        foreach ([$salt, 'bad-id'] as $ingredientId) {
            try {
                $this->updateQuantity(self::LAIA, $recipeId, $ingredientId, 2);
                self::fail('Expected RecipeNotFound.');
            } catch (RecipeNotFound) {
                $this->addToAssertionCount(1);
            }
            try {
                $this->remove(self::LAIA, $recipeId, $ingredientId);
                self::fail('Expected RecipeNotFound.');
            } catch (RecipeNotFound) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function updateQuantity(string $actor, string $recipeId, string $ingredientId, int $quantity): void
    {
        (new UpdateIngredientHandler($this->updater, $this->access, $this->clock))(new UpdateIngredientCommand($actor, $recipeId, $ingredientId, $quantity));
    }

    private function remove(string $actor, string $recipeId, string $ingredientId): void
    {
        (new RemoveIngredientHandler($this->updater, $this->access, $this->clock))(new RemoveIngredientCommand($actor, $recipeId, $ingredientId));
    }
}
