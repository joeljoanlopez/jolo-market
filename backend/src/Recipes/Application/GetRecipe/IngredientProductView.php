<?php

declare(strict_types=1);

namespace App\Recipes\Application\GetRecipe;

/**
 * Fresh catalog data of a product ingredient (PD-22). A product the catalog no longer has keeps
 * only its id and is not available.
 */
final readonly class IngredientProductView
{
    public function __construct(
        public string $id,
        public ?string $name,
        public ?string $brand,
        public ?string $supermarketId,
        public ?string $supermarketName,
        public ?int $priceCents,
        public ?string $imageUrl,
        public bool $available,
    ) {
    }
}
