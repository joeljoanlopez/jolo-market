<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure\Api;

use App\Receipts\Application\GetReceipt\GetReceiptHandler;
use App\Receipts\Application\GetReceipt\GetReceiptQuery;
use App\Receipts\Application\GetReceiptPhoto\GetReceiptPhotoHandler;
use App\Receipts\Application\GetReceiptPhoto\GetReceiptPhotoQuery;
use App\Receipts\Application\LinkLists\LinkReceiptToListCommand;
use App\Receipts\Application\LinkLists\LinkReceiptToListHandler;
use App\Receipts\Application\LinkLists\UnlinkReceiptFromListCommand;
use App\Receipts\Application\LinkLists\UnlinkReceiptFromListHandler;
use App\Receipts\Application\ManageReceipt\DuplicateReceiptCommand;
use App\Receipts\Application\ManageReceipt\DuplicateReceiptHandler;
use App\Receipts\Application\ManageReceipt\LeaveReceiptCommand;
use App\Receipts\Application\ManageReceipt\LeaveReceiptHandler;
use App\Receipts\Application\ManageReceipt\RegenerateReceiptShareTokenCommand;
use App\Receipts\Application\ManageReceipt\RegenerateReceiptShareTokenHandler;
use App\Receipts\Application\ManageReceipt\RemoveReceiptRecipientCommand;
use App\Receipts\Application\ManageReceipt\RemoveReceiptRecipientHandler;
use App\Receipts\Application\ReceiptReadingQueueUnavailable;
use App\Receipts\Application\RereadReceipt\RereadReceiptCommand;
use App\Receipts\Application\RereadReceipt\RereadReceiptHandler;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * One receipt (PD-182 to PD-186): seen by its owner, its recipients and the members of its linked
 * lists, who can also duplicate it and read it again (PD-235); shared, linked and unlinked by its owner only. Anyone else gets
 * a 404 (PD-15).
 */
#[AsController]
final readonly class ReceiptController
{
    public function __construct(
        private GetReceiptHandler $getReceipt,
        private GetReceiptPhotoHandler $getPhoto,
        private RegenerateReceiptShareTokenHandler $regenerateShareToken,
        private RemoveReceiptRecipientHandler $removeRecipient,
        private LeaveReceiptHandler $leave,
        private LinkReceiptToListHandler $link,
        private UnlinkReceiptFromListHandler $unlink,
        private DuplicateReceiptHandler $duplicate,
        private RereadReceiptHandler $reread,
    ) {
    }

    #[Route('/api/receipts/{receiptId}', name: 'api_receipts_get', methods: ['GET'])]
    public function get(#[CurrentUser] UserInterface $actor, string $receiptId): JsonResponse
    {
        return new JsonResponse(ReceiptJson::receipt(($this->getReceipt)(new GetReceiptQuery($actor->getUserIdentifier(), $receiptId))));
    }

    /**
     * The stored image, for whoever may see the receipt (PD-182). Its type is the one detected on
     * upload, never the client's.
     */
    #[Route('/api/receipts/{receiptId}/photo', name: 'api_receipts_photo', methods: ['GET'])]
    public function photo(#[CurrentUser] UserInterface $actor, string $receiptId): Response
    {
        $photo = ($this->getPhoto)(new GetReceiptPhotoQuery($actor->getUserIdentifier(), $receiptId));

        $response = new Response($photo->contents, Response::HTTP_OK, [
            'Content-Type' => $photo->mediaType,
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->setMaxAge(3600);

        return $response;
    }

    #[Route('/api/receipts/{receiptId}/share-token', name: 'api_receipts_share_token', methods: ['POST'])]
    public function regenerateShareToken(#[CurrentUser] UserInterface $actor, string $receiptId): JsonResponse
    {
        $token = ($this->regenerateShareToken)(new RegenerateReceiptShareTokenCommand($actor->getUserIdentifier(), $receiptId));

        return new JsonResponse(['shareToken' => $token]);
    }

    #[Route('/api/receipts/{receiptId}/recipients/{userId}', name: 'api_receipts_remove_recipient', methods: ['DELETE'])]
    public function removeRecipient(#[CurrentUser] UserInterface $actor, string $receiptId, string $userId): Response
    {
        ($this->removeRecipient)(new RemoveReceiptRecipientCommand($actor->getUserIdentifier(), $receiptId, $userId));

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/receipts/{receiptId}/leave', name: 'api_receipts_leave', methods: ['POST'])]
    public function leave(#[CurrentUser] UserInterface $actor, string $receiptId): Response
    {
        ($this->leave)(new LeaveReceiptCommand($actor->getUserIdentifier(), $receiptId));

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/receipts/{receiptId}/lists/{listId}', name: 'api_receipts_link_list', methods: ['PUT'])]
    public function link(#[CurrentUser] UserInterface $actor, string $receiptId, string $listId): Response
    {
        ($this->link)(new LinkReceiptToListCommand($actor->getUserIdentifier(), $receiptId, $listId));

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/receipts/{receiptId}/lists/{listId}', name: 'api_receipts_unlink_list', methods: ['DELETE'])]
    public function unlink(#[CurrentUser] UserInterface $actor, string $receiptId, string $listId): Response
    {
        ($this->unlink)(new UnlinkReceiptFromListCommand($actor->getUserIdentifier(), $receiptId, $listId));

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/receipts/{receiptId}/duplicate', name: 'api_receipts_duplicate', methods: ['POST'])]
    public function duplicate(#[CurrentUser] UserInterface $actor, string $receiptId): JsonResponse
    {
        $copyId = ($this->duplicate)(new DuplicateReceiptCommand($actor->getUserIdentifier(), $receiptId));

        return new JsonResponse(['id' => $copyId], Response::HTTP_CREATED);
    }

    /**
     * "Volver a leer" (PD-234 to PD-236): the worker reads the draft's photo again, so this answers at once. When it
     * cannot be queued it is a 502 and the draft stays (as PD-230).
     */
    #[Route('/api/receipts/{receiptId}/reread', name: 'api_receipts_reread', methods: ['POST'])]
    public function reread(#[CurrentUser] UserInterface $actor, string $receiptId): Response
    {
        try {
            ($this->reread)(new RereadReceiptCommand($actor->getUserIdentifier(), $receiptId));
        } catch (ReceiptReadingQueueUnavailable $exception) {
            throw new HttpException(Response::HTTP_BAD_GATEWAY, 'The reading could not be queued.', $exception);
        }

        return new Response(null, Response::HTTP_ACCEPTED);
    }
}
