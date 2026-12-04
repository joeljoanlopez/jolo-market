<?php

declare(strict_types=1);

namespace App\Tests\Functional\Recipes\Infrastructure\Api;

use App\Identity\Domain\ValueObject\Username;
use PHPUnit\Framework\Attributes\Test;

final class RecipesApiTest extends RecipesApiTestCase
{
    #[Test]
    public function the_recipe_book_needs_a_session(): void
    {
        $this->send('GET', '/api/recipes');

        self::assertResponseStatusCodeSame(401);
    }

    #[Test]
    public function a_user_creates_recipes_and_sees_them_ordered_by_name(): void
    {
        $this->actAs('maria');
        $zanahorias = $this->createRecipe('zanahorias');
        $albondigas = $this->createRecipe('Álbondigas');

        $this->send('GET', '/api/recipes');

        self::assertResponseIsSuccessful();
        self::assertSame([
            'mine' => [
                ['id' => $albondigas, 'name' => 'Álbondigas', 'ingredientCount' => 0, 'ownerUsername' => 'maria', 'lists' => []],
                ['id' => $zanahorias, 'name' => 'zanahorias', 'ingredientCount' => 0, 'ownerUsername' => 'maria', 'lists' => []],
            ],
            'shared' => [],
        ], $this->json());
    }

    #[Test]
    public function an_invalid_name_is_unprocessable(): void
    {
        $this->actAs('maria');

        $this->send('POST', '/api/recipes', ['name' => str_repeat('a', 81)]);
        $this->assertProblem(422);

        $this->send('POST', '/api/recipes', []);
        $this->assertProblem(422);
    }

    #[Test]
    public function opening_the_link_saves_the_recipe_as_shared_with_its_owner_and_list(): void
    {
        $this->storeLists();
        $recipeId = $this->sharedRecipe();
        $this->send('PUT', '/api/recipes/'.$recipeId.'/lists/'.self::WEEKLY);
        self::assertResponseStatusCodeSame(204);

        $this->actAs('joan');
        $this->send('GET', '/api/recipes');
        self::assertSame(['mine' => [], 'shared' => [['id' => $recipeId, 'name' => 'Lentejas', 'ingredientCount' => 0, 'ownerUsername' => 'maria', 'lists' => []]]], $this->json());

        $this->actAs('pedro');
        $this->send('GET', '/api/recipes');
        $shared = $this->json()['shared'];
        self::assertIsArray($shared);
        self::assertIsArray($shared[0]);
        self::assertSame([['id' => self::WEEKLY, 'name' => 'Compra semanal']], $shared[0]['lists']);
    }

    #[Test]
    public function joining_answers_the_recipe_id_and_again_changes_nothing(): void
    {
        $this->actAs('maria');
        $recipeId = $this->createRecipe();
        $token = $this->recipeJson($recipeId)['shareToken'];
        self::assertIsString($token);

        $this->send('POST', '/api/recipes/join/'.$token);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['id' => $recipeId], $this->json());

        $this->actAs('joan');
        $this->send('POST', '/api/recipes/join/'.$token);
        $this->send('POST', '/api/recipes/join/'.$token);
        self::assertSame(['id' => $recipeId], $this->json());

        $this->actAs('maria');
        self::assertCount(1, (array) $this->recipeJson($recipeId)['recipients']);
    }

    #[Test]
    public function an_unknown_malformed_or_regenerated_link_is_not_found(): void
    {
        $recipeId = $this->sharedRecipe();
        $oldToken = $this->recipeJson($recipeId)['shareToken'];
        self::assertIsString($oldToken);
        $this->send('POST', '/api/recipes/'.$recipeId.'/share-token');
        self::assertResponseIsSuccessful();

        $this->actAs('laia');
        foreach ([$oldToken, 'bad', 'unknown-token-0000000000000000'] as $token) {
            $this->send('POST', '/api/recipes/join/'.$token);
            $this->assertProblem(404);
        }
    }

    #[Test]
    public function a_disabled_owner_keeps_their_recipes_for_their_recipients(): void
    {
        $recipeId = $this->sharedRecipe();
        $maria = $this->users()->findByUsername(Username::fromString('maria')) ?? self::fail('No maria.');
        $maria->disable();
        $this->users()->save($maria);

        $this->actAs('joan');
        $recipe = $this->recipeJson($recipeId);

        self::assertSame('Lentejas', $recipe['name']);
        self::assertSame(['id' => $this->maria, 'username' => 'maria'], $recipe['owner']);
    }
}
