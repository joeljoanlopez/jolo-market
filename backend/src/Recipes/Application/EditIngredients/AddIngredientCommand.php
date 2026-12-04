<?php

declare(strict_types=1);

namespace App\Recipes\Application\EditIngredients;

/**
 * $type is "text" (with $text) or "product" (with $productId). The quantity defaults to 1 (PD-133).
 */
final readonly class AddIngredientCommand
{
    public const string TEXT = 'text';
    public const string PRODUCT = 'product';

    public function __construct(
        public string $actorId,
        public string $recipeId,
        public string $type,
        public ?string $text = null,
        public ?string $productId = null,
        public ?int $quantity = null,
    ) {
    }
}
