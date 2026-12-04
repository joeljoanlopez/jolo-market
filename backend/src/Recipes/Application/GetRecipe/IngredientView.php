<?php

declare(strict_types=1);

namespace App\Recipes\Application\GetRecipe;

/**
 * $type is "text" (with $text) or "product" (with $product).
 */
final readonly class IngredientView
{
    public const string TEXT = 'text';
    public const string PRODUCT = 'product';

    public function __construct(
        public string $id,
        public int $quantity,
        public string $type,
        public ?string $text,
        public ?IngredientProductView $product,
    ) {
    }
}
