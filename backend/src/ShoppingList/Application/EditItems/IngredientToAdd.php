<?php

declare(strict_types=1);

namespace App\ShoppingList\Application\EditItems;

/**
 * One ingredient of a recipe to copy to a list (PD-135): free text or a product id, with a quantity.
 */
final readonly class IngredientToAdd
{
    private function __construct(
        public ?string $text,
        public ?string $productId,
        public int $quantity,
    ) {
    }

    public static function text(string $text, int $quantity): self
    {
        return new self($text, null, $quantity);
    }

    public static function product(string $productId, int $quantity): self
    {
        return new self(null, $productId, $quantity);
    }
}
