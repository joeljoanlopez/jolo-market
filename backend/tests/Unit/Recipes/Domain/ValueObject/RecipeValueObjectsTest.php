<?php

declare(strict_types=1);

namespace App\Tests\Unit\Recipes\Domain\ValueObject;

use App\Recipes\Domain\ValueObject\IngredientQuantity;
use App\Recipes\Domain\ValueObject\IngredientText;
use App\Recipes\Domain\ValueObject\InvalidIngredientQuantity;
use App\Recipes\Domain\ValueObject\InvalidIngredientText;
use App\Recipes\Domain\ValueObject\InvalidRecipeName;
use App\Recipes\Domain\ValueObject\InvalidShareToken;
use App\Recipes\Domain\ValueObject\RecipeName;
use App\Recipes\Domain\ValueObject\ShareToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RecipeValueObjectsTest extends TestCase
{
    #[Test]
    public function a_recipe_name_is_trimmed_and_may_have_80_characters(): void
    {
        self::assertSame('Lentejas', RecipeName::fromString("  Lentejas\n")->value());
        self::assertSame(str_repeat('ñ', 80), RecipeName::fromString(str_repeat('ñ', 80))->value());
    }

    #[Test]
    #[DataProvider('invalidNames')]
    public function a_recipe_name_is_refused_when_empty_or_longer_than_80_characters(string $name): void
    {
        $this->expectException(InvalidRecipeName::class);

        RecipeName::fromString($name);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidNames(): iterable
    {
        yield 'empty' => [''];
        yield 'only spaces' => ['   '];
        yield '81 characters' => [str_repeat('a', 81)];
    }

    #[Test]
    public function an_ingredient_text_is_trimmed_and_may_have_120_characters(): void
    {
        self::assertSame('sal', IngredientText::fromString(' sal ')->value());
        self::assertSame(str_repeat('a', 120), IngredientText::fromString(str_repeat('a', 120))->value());
    }

    #[Test]
    #[DataProvider('invalidTexts')]
    public function an_ingredient_text_is_refused_when_empty_or_longer_than_120_characters(string $text): void
    {
        $this->expectException(InvalidIngredientText::class);

        IngredientText::fromString($text);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidTexts(): iterable
    {
        yield 'empty' => [' '];
        yield '121 characters' => [str_repeat('a', 121)];
    }

    #[Test]
    public function an_ingredient_quantity_goes_from_1_to_99_and_defaults_to_1(): void
    {
        self::assertSame(1, IngredientQuantity::default()->value());
        self::assertSame(99, IngredientQuantity::of(99)->value());
        self::assertSame(5, IngredientQuantity::of(2)->add(IngredientQuantity::of(3))->value());
    }

    #[Test]
    #[DataProvider('invalidQuantities')]
    public function an_ingredient_quantity_out_of_range_is_refused(int $quantity): void
    {
        $this->expectException(InvalidIngredientQuantity::class);

        IngredientQuantity::of($quantity);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidQuantities(): iterable
    {
        yield 'zero' => [0];
        yield 'one hundred' => [100];
    }

    #[Test]
    public function a_share_token_is_refused_when_malformed(): void
    {
        $this->expectException(InvalidShareToken::class);

        ShareToken::fromString('too-short');
    }
}
