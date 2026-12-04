<?php

declare(strict_types=1);

namespace App\Recipes\Infrastructure\Api;

use App\Recipes\Application\CreateRecipe\CreateRecipeCommand;
use App\Recipes\Application\CreateRecipe\CreateRecipeHandler;
use App\Recipes\Application\GetMyRecipes\GetMyRecipesHandler;
use App\Recipes\Application\GetMyRecipes\GetMyRecipesQuery;
use App\Recipes\Application\JoinRecipe\JoinRecipeCommand;
use App\Recipes\Application\JoinRecipe\JoinRecipeHandler;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * The recipe book (PD-136, PD-138): reading it, creating recipes and following one by its link.
 */
#[AsController]
final readonly class RecipesController
{
    public function __construct(
        private GetMyRecipesHandler $getMyRecipes,
        private CreateRecipeHandler $createRecipe,
        private JoinRecipeHandler $joinRecipe,
    ) {
    }

    #[Route('/api/recipes', name: 'api_recipes_mine', methods: ['GET'])]
    public function mine(#[CurrentUser] UserInterface $actor): JsonResponse
    {
        return new JsonResponse(RecipeJson::book(($this->getMyRecipes)(new GetMyRecipesQuery($actor->getUserIdentifier()))));
    }

    #[Route('/api/recipes', name: 'api_recipes_create', methods: ['POST'])]
    public function create(#[CurrentUser] UserInterface $actor, Request $request): JsonResponse
    {
        $id = ($this->createRecipe)(new CreateRecipeCommand($actor->getUserIdentifier(), RecipeRequestBody::of($request)->requiredString('name')));

        return new JsonResponse(['id' => $id], Response::HTTP_CREATED);
    }

    /**
     * Matched before the /api/recipes/{id}/... routes, so no token can be taken for a recipe id.
     */
    #[Route('/api/recipes/join/{shareToken}', name: 'api_recipes_join', methods: ['POST'], priority: 1)]
    public function join(#[CurrentUser] UserInterface $actor, string $shareToken): JsonResponse
    {
        return new JsonResponse(['id' => ($this->joinRecipe)(new JoinRecipeCommand($actor->getUserIdentifier(), $shareToken))]);
    }
}
