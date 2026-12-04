<?php

declare(strict_types=1);

namespace App\Tests\Integration\Recipes\Infrastructure\Catalog;

use App\Catalog\Application\GetProduct\GetProductsHandler;
use App\Catalog\Application\GetProduct\ProductView;
use App\Recipes\Application\RecipeProduct;
use App\Recipes\Domain\ValueObject\ProductId;
use App\Recipes\Infrastructure\Catalog\CatalogRecipeProductCatalog;
use App\Tests\Support\Catalog\InMemoryProductViewReadModel;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class CatalogRecipeProductCatalogTest extends KernelTestCase
{
    private const string MILK = '0191bbbb-0000-7000-8000-000000000001';
    private const string UNKNOWN = '0191bbbb-0000-7000-8000-000000000099';

    #[Test]
    public function it_reads_products_by_id_through_the_catalog_query_api(): void
    {
        $readModel = new InMemoryProductViewReadModel();
        $readModel->add(new ProductView(self::MILK, 'Leche entera', 'Hacendado', 'mercadona', 'Mercadona', 1000, 'l', 125, 125, 'l', 'https://img/milk.jpg', false, 'dairy-and-eggs'));
        $catalog = new CatalogRecipeProductCatalog(new GetProductsHandler($readModel));

        self::assertEquals(
            [self::MILK => new RecipeProduct(self::MILK, 'Leche entera', 'Hacendado', 'mercadona', 'Mercadona', 125, 'https://img/milk.jpg', false)],
            $catalog->findByIds([ProductId::fromString(self::MILK), ProductId::fromString(self::UNKNOWN)]),
        );
    }

    #[Test]
    public function it_is_the_catalog_the_application_gets(): void
    {
        self::assertInstanceOf(CatalogRecipeProductCatalog::class, self::getContainer()->get('test.recipes.product_catalog'));
    }
}
