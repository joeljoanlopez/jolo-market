<?php

declare(strict_types=1);

namespace App\Recipes\Domain\Model;

use App\Recipes\Domain\ValueObject\ProductId;

/**
 * A concrete catalog product. Its name, price and availability are always read fresh from the
 * catalog, so they are not stored here; an unavailable product stays (PD-133).
 */
final readonly class ProductIngredient implements IngredientContent
{
    public function __construct(public ProductId $productId)
    {
    }
}
