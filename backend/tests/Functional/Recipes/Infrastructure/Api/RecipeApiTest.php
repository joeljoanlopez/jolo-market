<?php

declare(strict_types=1);

namespace App\Tests\Functional\Recipes\Infrastructure\Api;

use PHPUnit\Framework\Attributes\Test;

final class RecipeApiTest extends RecipesApiTestCase
{
    #[Test]
    public function the_owner_reads_the_recipe_with_its_link_recipients_lists_and_fresh_products(): void
    {
        $this->storeLists();
        $lentils = $this->seedProduct(1, 'Lentejas pardinas', 189, brand: 'Hacendado');
        $recipeId = $this->sharedRecipe();
        $this->send('PUT', '/api/recipes/'.$recipeId.'/lists/'.self::WEEKLY);
        $this->send('POST', '/api/recipes/'.$recipeId.'/ingredients', ['type' => 'text', 'text' => 'sal', 'quantity' => 2]);
        $salt = $this->json()['id'];
        $this->send('POST', '/api/recipes/'.$recipeId.'/ingredients', ['type' => 'product', 'productId' => $lentils]);
        $product = $this->json()['id'];

        $recipe = $this->recipeJson($recipeId);

        self::assertSame($recipeId, $recipe['id']);
        self::assertSame('Lentejas', $recipe['name']);
        self::assertSame('owner', $recipe['role']);
        self::assertIsInt($recipe['version']);
        self::assertSame(['id' => $this->maria, 'username' => 'maria'], $recipe['owner']);
        self::assertSame([
            ['id' => $salt, 'quantity' => 2, 'type' => 'text', 'text' => 'sal', 'product' => null],
            ['id' => $product, 'quantity' => 1, 'type' => 'product', 'text' => null, 'product' => [
                'id' => $lentils, 'name' => 'Lentejas pardinas', 'brand' => 'Hacendado', 'supermarketId' => 'mercadona', 'supermarketName' => 'Mercadona', 'priceCents' => 189, 'imageUrl' => null, 'available' => true,
            ]],
        ], $recipe['ingredients']);
        self::assertIsString($recipe['shareToken']);
        self::assertSame([['id' => $this->joan, 'username' => 'joan']], $recipe['recipients']);
        self::assertSame([['id' => self::WEEKLY, 'name' => 'Compra semanal']], $recipe['linkedLists']);
        self::assertResponseHeaderSame('ETag', '"'.$recipe['version'].'"');
    }

    #[Test]
    public function an_unchanged_recipe_answers_304_to_its_etag(): void
    {
        $recipeId = $this->sharedRecipe();
        $version = $this->recipeJson($recipeId)['version'];
        self::assertIsInt($version);
        $etag = (string) $version;

        $this->send('GET', '/api/recipes/'.$recipeId, headers: ['HTTP_IF_NONE_MATCH' => '"'.$etag.'"']);
        self::assertResponseStatusCodeSame(304);

        $this->send('PATCH', '/api/recipes/'.$recipeId, ['name' => 'Lentejas estofadas']);
        $this->send('GET', '/api/recipes/'.$recipeId, headers: ['HTTP_IF_NONE_MATCH' => '"'.$etag.'"']);
        self::assertResponseStatusCodeSame(200);
    }

    #[Test]
    public function a_recipient_sees_and_renames_the_recipe_without_the_owner_data(): void
    {
        $recipeId = $this->sharedRecipe();
        $this->actAs('joan');

        $this->send('PATCH', '/api/recipes/'.$recipeId, ['name' => 'Lentejas de Joan']);
        self::assertResponseStatusCodeSame(204);

        $recipe = $this->recipeJson($recipeId);
        self::assertSame('recipient', $recipe['role']);
        self::assertSame('Lentejas de Joan', $recipe['name']);
        self::assertNull($recipe['shareToken']);
        self::assertSame([], $recipe['recipients']);
        self::assertSame([], $recipe['linkedLists']);
    }

    #[Test]
    public function strangers_and_unknown_recipes_are_not_found(): void
    {
        $recipeId = $this->sharedRecipe();
        $this->actAs('laia');

        foreach ([['GET', $recipeId], ['PATCH', $recipeId], ['DELETE', $recipeId], ['GET', self::UNKNOWN], ['GET', 'bad-id']] as [$method, $id]) {
            $this->send($method, '/api/recipes/'.$id, 'PATCH' === $method ? ['name' => 'Otra'] : null);
            $this->assertProblem(404);
        }
        $this->send('POST', '/api/recipes/'.$recipeId.'/duplicate');
        $this->assertProblem(404);
    }

    #[Test]
    public function owner_only_actions_by_a_recipient_are_not_found(): void
    {
        $this->storeLists();
        $recipeId = $this->sharedRecipe();
        $this->actAs('joan');

        foreach ([
            ['DELETE', '/api/recipes/'.$recipeId],
            ['POST', '/api/recipes/'.$recipeId.'/share-token'],
            ['DELETE', '/api/recipes/'.$recipeId.'/recipients/'.$this->joan],
            ['PUT', '/api/recipes/'.$recipeId.'/lists/'.self::PARTY],
            ['DELETE', '/api/recipes/'.$recipeId.'/lists/'.self::PARTY],
        ] as [$method, $uri]) {
            $this->send($method, $uri);
            $this->assertProblem(404);
        }
    }

    #[Test]
    public function the_owner_deletes_the_recipe_for_everyone(): void
    {
        $recipeId = $this->sharedRecipe();

        $this->send('DELETE', '/api/recipes/'.$recipeId);
        self::assertResponseStatusCodeSame(204);

        $this->actAs('joan');
        $this->send('GET', '/api/recipes/'.$recipeId);
        $this->assertProblem(404);
    }

    #[Test]
    public function the_owner_regenerates_the_link_and_the_recipients_stay(): void
    {
        $recipeId = $this->sharedRecipe();
        $old = $this->recipeJson($recipeId)['shareToken'];

        $this->send('POST', '/api/recipes/'.$recipeId.'/share-token');

        self::assertResponseIsSuccessful();
        $new = $this->json()['shareToken'] ?? null;
        self::assertIsString($new);
        self::assertNotSame($old, $new);
        self::assertSame($new, $this->recipeJson($recipeId)['shareToken']);
        self::assertCount(1, (array) $this->recipeJson($recipeId)['recipients']);
    }

    #[Test]
    public function the_owner_removes_a_recipient_and_an_unknown_one_is_not_found(): void
    {
        $recipeId = $this->sharedRecipe();

        $this->send('DELETE', '/api/recipes/'.$recipeId.'/recipients/'.$this->joan);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->recipeJson($recipeId)['recipients']);

        $this->send('DELETE', '/api/recipes/'.$recipeId.'/recipients/'.$this->joan);
        $this->assertProblem(404);
    }

    #[Test]
    public function a_recipient_stops_following_and_the_owner_cannot(): void
    {
        $recipeId = $this->sharedRecipe();

        $this->send('POST', '/api/recipes/'.$recipeId.'/leave');
        $this->assertProblem(409);

        $this->actAs('joan');
        $this->send('POST', '/api/recipes/'.$recipeId.'/leave');
        self::assertResponseStatusCodeSame(204);
        $this->send('GET', '/api/recipes/'.$recipeId);
        $this->assertProblem(404);
    }

    #[Test]
    public function a_list_member_sees_the_recipe_but_cannot_stop_following_it(): void
    {
        $this->storeLists();
        $this->actAs('maria');
        $recipeId = $this->createRecipe();
        $this->send('PUT', '/api/recipes/'.$recipeId.'/lists/'.self::WEEKLY);

        $this->actAs('pedro');
        self::assertSame('list', $this->recipeJson($recipeId)['role']);
        $this->send('POST', '/api/recipes/'.$recipeId.'/leave');
        $this->assertProblem(409);
    }

    #[Test]
    public function linking_a_list_the_owner_cannot_use_is_not_found_and_unlinking_works(): void
    {
        $this->storeLists();
        $this->actAs('maria');
        $recipeId = $this->createRecipe();

        $this->send('PUT', '/api/recipes/'.$recipeId.'/lists/'.self::PARTY);
        $this->assertProblem(404);

        $this->send('PUT', '/api/recipes/'.$recipeId.'/lists/'.self::WEEKLY);
        $this->send('DELETE', '/api/recipes/'.$recipeId.'/lists/'.self::WEEKLY);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->recipeJson($recipeId)['linkedLists']);
    }

    #[Test]
    public function anyone_with_access_duplicates_the_recipe_as_their_own(): void
    {
        $recipeId = $this->sharedRecipe();
        $this->send('POST', '/api/recipes/'.$recipeId.'/ingredients', ['type' => 'text', 'text' => 'sal']);
        $this->actAs('joan');

        $this->send('POST', '/api/recipes/'.$recipeId.'/duplicate');

        self::assertResponseStatusCodeSame(201);
        $copyId = $this->json()['id'] ?? null;
        self::assertIsString($copyId);
        $copy = $this->recipeJson($copyId);
        self::assertSame('owner', $copy['role']);
        self::assertSame('Lentejas', $copy['name']);
        self::assertCount(1, (array) $copy['ingredients']);
        self::assertSame([], $copy['recipients']);
    }
}
