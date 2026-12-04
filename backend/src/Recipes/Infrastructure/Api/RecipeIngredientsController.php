<?php

declare(strict_types=1);

namespace App\Recipes\Infrastructure\Api;

use App\Recipes\Application\EditIngredients\AddIngredientCommand;
use App\Recipes\Application\EditIngredients\AddIngredientHandler;
use App\Recipes\Application\EditIngredients\RemoveIngredientCommand;
use App\Recipes\Application\EditIngredients\RemoveIngredientHandler;
use App\Recipes\Application\EditIngredients\UpdateIngredientCommand;
use App\Recipes\Application\EditIngredients\UpdateIngredientHandler;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * The ingredients of a recipe (PD-133), for the owner, the recipients and the list members.
 */
#[AsController]
final readonly class RecipeIngredientsController
{
    public function __construct(
        private AddIngredientHandler $add,
        private UpdateIngredientHandler $update,
        private RemoveIngredientHandler $remove,
    ) {
    }

    #[Route('/api/recipes/{id}/ingredients', name: 'api_recipes_ingredients_add', methods: ['POST'])]
    public function add(#[CurrentUser] UserInterface $actor, string $id, Request $request): JsonResponse
    {
        $body = RecipeRequestBody::of($request);
        $ingredientId = ($this->add)(new AddIngredientCommand(
            $actor->getUserIdentifier(),
            $id,
            $body->requiredString('type'),
            $body->string('text'),
            $body->string('productId'),
            $body->int('quantity'),
        ));

        return new JsonResponse(['id' => $ingredientId], Response::HTTP_CREATED);
    }

    #[Route('/api/recipes/{id}/ingredients/{ingredientId}', name: 'api_recipes_ingredients_update', methods: ['PATCH'])]
    public function update(#[CurrentUser] UserInterface $actor, string $id, string $ingredientId, Request $request): Response
    {
        ($this->update)(new UpdateIngredientCommand($actor->getUserIdentifier(), $id, $ingredientId, RecipeRequestBody::of($request)->requiredInt('quantity')));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/recipes/{id}/ingredients/{ingredientId}', name: 'api_recipes_ingredients_remove', methods: ['DELETE'])]
    public function remove(#[CurrentUser] UserInterface $actor, string $id, string $ingredientId): Response
    {
        ($this->remove)(new RemoveIngredientCommand($actor->getUserIdentifier(), $id, $ingredientId));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
