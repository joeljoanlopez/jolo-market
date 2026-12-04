<?php

declare(strict_types=1);

namespace App\Recipes\Application;

use App\Recipes\Domain\ValueObject\ProductId;

/**
 * Port to the Catalog context (E18.6): fresh product data for ingredients (PD-22).
 */
interface RecipeProductCatalog
{
    /**
     * @param list<ProductId> $ids
     *
     * @return array<string, RecipeProduct> by product id, available or not; unknown ids are left out
     */
    public function findByIds(array $ids): array;
}
