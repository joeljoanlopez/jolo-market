<?php

declare(strict_types=1);

namespace App\Recipes\Infrastructure\Catalog;

use App\Catalog\Application\GetProduct\GetProductsHandler;
use App\Catalog\Application\GetProduct\GetProductsQuery;
use App\Recipes\Application\RecipeProduct;
use App\Recipes\Application\RecipeProductCatalog;
use App\Recipes\Domain\ValueObject\ProductId;

/**
 * Reads products through Catalog's application query API (E18.6), never its domain (Deptrac).
 */
final readonly class CatalogRecipeProductCatalog implements RecipeProductCatalog
{
    public function __construct(private GetProductsHandler $getProducts)
    {
    }

    public function findByIds(array $ids): array
    {
        $views = ($this->getProducts)(new GetProductsQuery(array_map(static fn (ProductId $id): string => $id->value(), $ids)));

        $products = [];
        foreach ($views as $id => $view) {
            $products[$id] = new RecipeProduct($view->productId, $view->name, $view->brand, $view->supermarketId, $view->supermarketName, $view->priceCents, $view->imageUrl, $view->available);
        }

        return $products;
    }
}
