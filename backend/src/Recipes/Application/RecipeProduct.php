<?php

declare(strict_types=1);

namespace App\Recipes\Application;

/**
 * What a recipe shows of a Catalog product, with its current price.
 */
final readonly class RecipeProduct
{
    public function __construct(
        public string $productId,
        public string $name,
        public ?string $brand,
        public string $supermarketId,
        public string $supermarketName,
        public int $priceCents,
        public ?string $imageUrl,
        public bool $available,
    ) {
    }
}
