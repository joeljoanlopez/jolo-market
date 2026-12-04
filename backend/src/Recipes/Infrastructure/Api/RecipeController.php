<?php

declare(strict_types=1);

namespace App\Recipes\Infrastructure\Api;

use App\Recipes\Application\AddRecipeToList\AddRecipeToListCommand;
use App\Recipes\Application\AddRecipeToList\AddRecipeToListHandler;
use App\Recipes\Application\GetRecipe\GetRecipeHandler;
use App\Recipes\Application\GetRecipe\GetRecipeQuery;
use App\Recipes\Application\LinkLists\LinkRecipeToListCommand;
use App\Recipes\Application\LinkLists\LinkRecipeToListHandler;
use App\Recipes\Application\LinkLists\UnlinkRecipeFromListCommand;
use App\Recipes\Application\LinkLists\UnlinkRecipeFromListHandler;
use App\Recipes\Application\ManageRecipe\DeleteRecipeCommand;
use App\Recipes\Application\ManageRecipe\DeleteRecipeHandler;
use App\Recipes\Application\ManageRecipe\DuplicateRecipeCommand;
use App\Recipes\Application\ManageRecipe\DuplicateRecipeHandler;
use App\Recipes\Application\ManageRecipe\LeaveRecipeCommand;
use App\Recipes\Application\ManageRecipe\LeaveRecipeHandler;
use App\Recipes\Application\ManageRecipe\RegenerateRecipeShareTokenCommand;
use App\Recipes\Application\ManageRecipe\RegenerateRecipeShareTokenHandler;
use App\Recipes\Application\ManageRecipe\RemoveRecipientCommand;
use App\Recipes\Application\ManageRecipe\RemoveRecipientHandler;
use App\Recipes\Application\ManageRecipe\RenameRecipeCommand;
use App\Recipes\Application\ManageRecipe\RenameRecipeHandler;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * One recipe: reading it (with ETag, PD-174), the owner and shared actions on it (PD-137, PD-139,
 * PD-171) and adding it to a list (PD-135).
 */
#[AsController]
final readonly class RecipeController
{
    public function __construct(
        private GetRecipeHandler $getRecipe,
        private RenameRecipeHandler $rename,
        private DeleteRecipeHandler $delete,
        private RegenerateRecipeShareTokenHandler $regenerateShareToken,
        private RemoveRecipientHandler $removeRecipient,
        private LeaveRecipeHandler $leave,
        private DuplicateRecipeHandler $duplicate,
        private LinkRecipeToListHandler $link,
        private UnlinkRecipeFromListHandler $unlink,
        private AddRecipeToListHandler $addToList,
    ) {
    }

    /**
     * The SPA polls this like an open list (PD-174); while the version stays the same it gets a bodiless 304.
     */
    #[Route('/api/recipes/{id}', name: 'api_recipes_get', methods: ['GET'])]
    public function get(#[CurrentUser] UserInterface $actor, string $id, Request $request): Response
    {
        $recipe = ($this->getRecipe)(new GetRecipeQuery($actor->getUserIdentifier(), $id));

        $response = new JsonResponse(RecipeJson::of($recipe));
        $response->setEtag((string) $recipe->version);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-cache');
        $response->isNotModified($request);

        return $response;
    }

    #[Route('/api/recipes/{id}', name: 'api_recipes_rename', methods: ['PATCH'])]
    public function rename(#[CurrentUser] UserInterface $actor, string $id, Request $request): Response
    {
        ($this->rename)(new RenameRecipeCommand($actor->getUserIdentifier(), $id, RecipeRequestBody::of($request)->requiredString('name')));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/recipes/{id}', name: 'api_recipes_delete', methods: ['DELETE'])]
    public function delete(#[CurrentUser] UserInterface $actor, string $id): Response
    {
        ($this->delete)(new DeleteRecipeCommand($actor->getUserIdentifier(), $id));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/recipes/{id}/share-token', name: 'api_recipes_share_token', methods: ['POST'])]
    public function regenerateShareToken(#[CurrentUser] UserInterface $actor, string $id): JsonResponse
    {
        $token = ($this->regenerateShareToken)(new RegenerateRecipeShareTokenCommand($actor->getUserIdentifier(), $id));

        return new JsonResponse(['shareToken' => $token]);
    }

    #[Route('/api/recipes/{id}/recipients/{userId}', name: 'api_recipes_remove_recipient', methods: ['DELETE'])]
    public function removeRecipient(#[CurrentUser] UserInterface $actor, string $id, string $userId): Response
    {
        ($this->removeRecipient)(new RemoveRecipientCommand($actor->getUserIdentifier(), $id, $userId));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/recipes/{id}/leave', name: 'api_recipes_leave', methods: ['POST'])]
    public function leave(#[CurrentUser] UserInterface $actor, string $id): Response
    {
        ($this->leave)(new LeaveRecipeCommand($actor->getUserIdentifier(), $id));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/recipes/{id}/duplicate', name: 'api_recipes_duplicate', methods: ['POST'])]
    public function duplicate(#[CurrentUser] UserInterface $actor, string $id): JsonResponse
    {
        $copyId = ($this->duplicate)(new DuplicateRecipeCommand($actor->getUserIdentifier(), $id));

        return new JsonResponse(['id' => $copyId], Response::HTTP_CREATED);
    }

    #[Route('/api/recipes/{id}/lists/{listId}', name: 'api_recipes_link_list', methods: ['PUT'])]
    public function link(#[CurrentUser] UserInterface $actor, string $id, string $listId): Response
    {
        ($this->link)(new LinkRecipeToListCommand($actor->getUserIdentifier(), $id, $listId));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/recipes/{id}/lists/{listId}', name: 'api_recipes_unlink_list', methods: ['DELETE'])]
    public function unlink(#[CurrentUser] UserInterface $actor, string $id, string $listId): Response
    {
        ($this->unlink)(new UnlinkRecipeFromListCommand($actor->getUserIdentifier(), $id, $listId));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/recipes/{id}/add-to-list', name: 'api_recipes_add_to_list', methods: ['POST'])]
    public function addToList(#[CurrentUser] UserInterface $actor, string $id, Request $request): JsonResponse
    {
        $result = ($this->addToList)(new AddRecipeToListCommand($actor->getUserIdentifier(), $id, RecipeRequestBody::of($request)->requiredString('listId')));

        return new JsonResponse(['added' => $result->added, 'alreadyInList' => $result->alreadyInList, 'unavailable' => $result->unavailable]);
    }
}
