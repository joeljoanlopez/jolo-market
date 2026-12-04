<?php

declare(strict_types=1);

namespace App\Tests\Unit\Recipes\Domain\Model;

use App\Recipes\Domain\Model\FreeTextIngredient;
use App\Recipes\Domain\Model\IngredientNotFound;
use App\Recipes\Domain\Model\ProductIngredient;
use App\Recipes\Domain\Model\Recipe;
use App\Recipes\Domain\Model\TooManyIngredients;
use App\Recipes\Domain\ValueObject\IngredientId;
use App\Recipes\Domain\ValueObject\IngredientQuantity;
use App\Recipes\Domain\ValueObject\IngredientText;
use App\Recipes\Domain\ValueObject\InvalidIngredientQuantity;
use App\Recipes\Domain\ValueObject\ProductId;
use App\Recipes\Domain\ValueObject\RecipeName;
use PHPUnit\Framework\Attributes\Test;

final class RecipeTest extends RecipeTestCase
{
    #[Test]
    public function the_creator_owns_a_new_recipe_with_no_ingredients_recipients_or_lists(): void
    {
        $recipe = $this->newRecipe();

        self::assertSame(self::RECIPE, $recipe->id()->value());
        self::assertTrue($recipe->isOwnedBy(self::user(self::MARIA)));
        self::assertFalse($recipe->isOwnedBy(self::user(self::JOAN)));
        self::assertSame('Lentejas', $recipe->name()->value());
        self::assertSame(self::TOKEN, $recipe->shareToken()->value());
        self::assertSame([], $recipe->ingredients());
        self::assertSame([], $recipe->recipients());
        self::assertSame([], $recipe->linkedListIds());
        self::assertEquals(self::at('10:00'), $recipe->createdAt());
        self::assertSame(1, $recipe->version());
        self::assertSame(0, $recipe->loadedVersion());
    }

    #[Test]
    public function a_stored_recipe_has_no_unsaved_changes_until_it_changes(): void
    {
        $recipe = $this->storedRecipe();
        self::assertFalse($recipe->hasUnsavedChanges());

        $recipe->rename(RecipeName::fromString('Lentejas con chorizo'), self::at('11:00'));

        self::assertSame('Lentejas con chorizo', $recipe->name()->value());
        self::assertSame(2, $recipe->version());
        self::assertEquals(self::at('11:00'), $recipe->updatedAt());
        self::assertTrue($recipe->hasUnsavedChanges());
    }

    #[Test]
    public function it_adds_free_text_ingredients_in_order_and_never_merges_them(): void
    {
        $recipe = $this->newRecipe();

        $first = $this->addText($recipe, 'sal', 1);
        $second = $this->addText($recipe, 'sal', 2);

        self::assertFalse($first->equals($second));
        self::assertSame([['text', 'sal', 1], ['text', 'sal', 2]], self::contents($recipe));
        self::assertSame(3, $recipe->version());
    }

    #[Test]
    public function it_adds_a_product_ingredient_with_its_quantity(): void
    {
        $recipe = $this->newRecipe();

        $id = $this->addProduct($recipe, self::LENTILS, 2);

        self::assertTrue($recipe->ingredients()[0]->id()->equals($id));
        self::assertSame([['product', self::LENTILS, 2]], self::contents($recipe));
    }

    #[Test]
    public function a_product_already_in_the_recipe_gets_the_quantity_added(): void
    {
        $recipe = $this->newRecipe();
        $first = $this->addProduct($recipe, self::LENTILS, 2);

        $merged = $this->addProduct($recipe, self::LENTILS, 3);

        self::assertTrue($merged->equals($first));
        self::assertSame([['product', self::LENTILS, 5]], self::contents($recipe));
    }

    #[Test]
    public function adding_a_product_above_99_units_is_refused_and_changes_nothing(): void
    {
        $recipe = $this->newRecipe();
        $this->addProduct($recipe, self::LENTILS, 90);
        $version = $recipe->version();

        try {
            $this->addProduct($recipe, self::LENTILS, 10);
            self::fail('Expected InvalidIngredientQuantity.');
        } catch (InvalidIngredientQuantity) {
        }

        self::assertSame([['product', self::LENTILS, 90]], self::contents($recipe));
        self::assertSame($version, $recipe->version());
    }

    #[Test]
    public function the_51st_ingredient_is_refused(): void
    {
        $recipe = $this->newRecipe();
        for ($i = 1; $i <= Recipe::MAX_INGREDIENTS - 1; ++$i) {
            $this->addText($recipe, 'ingrediente '.$i, 1);
        }
        $this->addProduct($recipe, self::LENTILS, 1);

        // A repeated product is not a new ingredient, so it still fits.
        $this->addProduct($recipe, self::LENTILS, 1);
        self::assertCount(50, $recipe->ingredients());

        $this->expectException(TooManyIngredients::class);
        $this->addProduct($recipe, self::CHORIZO, 1);
    }

    #[Test]
    public function the_51st_free_text_ingredient_is_refused(): void
    {
        $recipe = $this->newRecipe();
        for ($i = 1; $i <= Recipe::MAX_INGREDIENTS; ++$i) {
            $this->addText($recipe, 'ingrediente '.$i, 1);
        }

        $this->expectException(TooManyIngredients::class);
        $this->addText($recipe, 'uno más', 1);
    }

    #[Test]
    public function it_changes_the_quantity_of_an_ingredient(): void
    {
        $recipe = $this->newRecipe();
        $id = $this->addText($recipe, 'sal', 1);

        $recipe->changeIngredientQuantity($id, IngredientQuantity::of(4), self::at('11:00'));

        self::assertSame([['text', 'sal', 4]], self::contents($recipe));
        self::assertSame(3, $recipe->version());
    }

    #[Test]
    public function setting_the_same_quantity_is_not_a_change(): void
    {
        $recipe = $this->newRecipe();
        $id = $this->addText($recipe, 'sal', 2);

        $recipe->changeIngredientQuantity($id, IngredientQuantity::of(2), self::at('11:00'));

        self::assertSame(2, $recipe->version());
    }

    #[Test]
    public function it_removes_an_ingredient(): void
    {
        $recipe = $this->newRecipe();
        $salt = $this->addText($recipe, 'sal', 1);
        $this->addProduct($recipe, self::LENTILS, 1);

        $recipe->removeIngredient($salt, self::at('11:00'));

        self::assertSame([['product', self::LENTILS, 1]], self::contents($recipe));
    }

    #[Test]
    public function changing_an_unknown_ingredient_fails(): void
    {
        $recipe = $this->newRecipe();

        $this->expectException(IngredientNotFound::class);
        $recipe->changeIngredientQuantity($this->nextIngredientId(), IngredientQuantity::of(2), self::at('11:00'));
    }

    #[Test]
    public function removing_an_unknown_ingredient_fails(): void
    {
        $recipe = $this->newRecipe();

        $this->expectException(IngredientNotFound::class);
        $recipe->removeIngredient($this->nextIngredientId(), self::at('11:00'));
    }

    private function storedRecipe(): Recipe
    {
        $recipe = $this->newRecipe();

        return Recipe::reconstitute(
            $recipe->id(),
            $recipe->ownerId(),
            $recipe->name(),
            $recipe->shareToken(),
            [],
            [],
            [],
            $recipe->createdAt(),
            $recipe->updatedAt(),
            1,
        );
    }

    private function addText(Recipe $recipe, string $text, int $quantity): IngredientId
    {
        $id = $this->nextIngredientId();
        $recipe->addFreeTextIngredient($id, IngredientText::fromString($text), IngredientQuantity::of($quantity), self::at('10:30'));

        return $id;
    }

    private function addProduct(Recipe $recipe, string $productId, int $quantity): IngredientId
    {
        return $recipe->addProductIngredient($this->nextIngredientId(), ProductId::fromString($productId), IngredientQuantity::of($quantity), self::at('10:30'));
    }

    /**
     * @return list<array{string, string, int}>
     */
    private static function contents(Recipe $recipe): array
    {
        $contents = [];
        foreach ($recipe->ingredients() as $ingredient) {
            $content = $ingredient->content();
            $contents[] = $content instanceof ProductIngredient
                ? ['product', $content->productId->value(), $ingredient->quantity()->value()]
                : ['text', $content instanceof FreeTextIngredient ? $content->text->value() : '', $ingredient->quantity()->value()];
        }

        return $contents;
    }
}
