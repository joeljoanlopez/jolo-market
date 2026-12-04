<?php

declare(strict_types=1);

namespace App\Tests\Functional\Recipes\Infrastructure\Api;

use PHPUnit\Framework\Attributes\Test;

final class RecipeIngredientsApiTest extends RecipesApiTestCase
{
    #[Test]
    public function a_recipient_adds_changes_and_removes_ingredients(): void
    {
        $lentils = $this->seedProduct(1, 'Lentejas', 189);
        $recipeId = $this->sharedRecipe();
        $this->actAs('joan');

        $this->send('POST', '/api/recipes/'.$recipeId.'/ingredients', ['type' => 'text', 'text' => 'sal']);
        self::assertResponseStatusCodeSame(201);
        $salt = $this->json()['id'] ?? null;
        self::assertIsString($salt);
        $this->send('POST', '/api/recipes/'.$recipeId.'/ingredients', ['type' => 'product', 'productId' => $lentils, 'quantity' => 2]);
        $this->send('POST', '/api/recipes/'.$recipeId.'/ingredients', ['type' => 'product', 'productId' => $lentils, 'quantity' => 3]);

        $this->send('PATCH', '/api/recipes/'.$recipeId.'/ingredients/'.$salt, ['quantity' => 4]);
        self::assertResponseStatusCodeSame(204);
        $ingredients = (array) $this->recipeJson($recipeId)['ingredients'];
        self::assertSame([4, 5], array_column($ingredients, 'quantity'));

        $this->send('DELETE', '/api/recipes/'.$recipeId.'/ingredients/'.$salt);
        self::assertResponseStatusCodeSame(204);
        self::assertCount(1, (array) $this->recipeJson($recipeId)['ingredients']);
    }

    #[Test]
    public function invalid_ingredients_are_unprocessable(): void
    {
        $gone = $this->seedProduct(1, 'Garbanzos', 99, available: false);
        $lentils = $this->seedProduct(2, 'Lentejas', 189);
        $this->actAs('maria');
        $recipeId = $this->createRecipe();
        $this->send('POST', '/api/recipes/'.$recipeId.'/ingredients', ['type' => 'product', 'productId' => $lentils, 'quantity' => 99]);

        foreach ([
            ['type' => 'text', 'text' => ' '],
            ['type' => 'text', 'text' => 'sal', 'quantity' => 0],
            ['type' => 'text', 'text' => 'sal', 'quantity' => 'dos'],
            ['type' => 'product', 'productId' => $gone],
            ['type' => 'product', 'productId' => $lentils],
            ['type' => 'photo'],
            [],
        ] as $body) {
            $this->send('POST', '/api/recipes/'.$recipeId.'/ingredients', $body);
            $this->assertProblem(422);
        }
    }

    #[Test]
    public function the_51st_ingredient_is_unprocessable(): void
    {
        $this->actAs('maria');
        $recipeId = $this->createRecipe();
        for ($i = 1; $i <= 50; ++$i) {
            $this->send('POST', '/api/recipes/'.$recipeId.'/ingredients', ['type' => 'text', 'text' => 'ingrediente '.$i]);
        }

        $this->send('POST', '/api/recipes/'.$recipeId.'/ingredients', ['type' => 'text', 'text' => 'uno más']);
        $this->assertProblem(422);
    }

    #[Test]
    public function an_unknown_ingredient_or_a_stranger_is_not_found(): void
    {
        $recipeId = $this->sharedRecipe();

        $this->send('PATCH', '/api/recipes/'.$recipeId.'/ingredients/bad-id', ['quantity' => 2]);
        $this->assertProblem(404);
        $this->send('DELETE', '/api/recipes/'.$recipeId.'/ingredients/'.self::UNKNOWN);
        $this->assertProblem(404);

        $this->actAs('laia');
        $this->send('POST', '/api/recipes/'.$recipeId.'/ingredients', ['type' => 'text', 'text' => 'sal']);
        $this->assertProblem(404);
    }

    #[Test]
    public function an_unavailable_product_stays_flagged(): void
    {
        $lentils = $this->seedProduct(1, 'Lentejas', 189);
        $this->actAs('maria');
        $recipeId = $this->createRecipe();
        $this->send('POST', '/api/recipes/'.$recipeId.'/ingredients', ['type' => 'product', 'productId' => $lentils]);
        $this->markUnavailable($lentils);

        $ingredients = (array) $this->recipeJson($recipeId)['ingredients'];
        self::assertIsArray($ingredients[0]);
        self::assertIsArray($ingredients[0]['product']);
        self::assertFalse($ingredients[0]['product']['available']);
    }
}
