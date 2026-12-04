<?php

declare(strict_types=1);

namespace App\Tests\Support\Recipes;

use App\Recipes\Application\RecipeProduct;
use App\Recipes\Application\RecipeProductCatalog;

final class InMemoryRecipeProductCatalog implements RecipeProductCatalog
{
    /** @var array<string, RecipeProduct> */
    private array $products = [];

    public function add(string $productId, string $name, int $priceCents, bool $available = true, string $supermarketId = 'mercadona', ?string $brand = null, ?string $imageUrl = null): void
    {
        $supermarketName = match ($supermarketId) {
            'mercadona' => 'Mercadona',
            'aldi' => 'Aldi',
            default => ucfirst($supermarketId),
        };
        $this->products[$productId] = new RecipeProduct($productId, $name, $brand, $supermarketId, $supermarketName, $priceCents, $imageUrl, $available);
    }

    public function findByIds(array $ids): array
    {
        $found = [];
        foreach ($ids as $id) {
            if (isset($this->products[$id->value()])) {
                $found[$id->value()] = $this->products[$id->value()];
            }
        }

        return $found;
    }
}
