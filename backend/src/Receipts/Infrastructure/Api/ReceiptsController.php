<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure\Api;

use App\Receipts\Application\GetMyReceipts\GetMyReceiptsHandler;
use App\Receipts\Application\GetMyReceipts\GetMyReceiptsQuery;
use App\Receipts\Application\GetSpending\GetSpendingHandler;
use App\Receipts\Application\GetSpending\GetSpendingQuery;
use App\Receipts\Application\JoinReceipt\JoinReceiptCommand;
use App\Receipts\Application\JoinReceipt\JoinReceiptHandler;
use App\Receipts\Application\UploadReceipt\InvalidReceiptPhoto;
use App\Receipts\Application\UploadReceipt\UploadReceiptCommand;
use App\Receipts\Application\UploadReceipt\UploadReceiptHandler;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * The receipts of a user (PD-182, PD-189, PD-190): their own and those shared with them, the
 * spending, uploading and following a receipt by its link. The list receipt URLs of E10 answer on
 * the same use cases until the UI moves to /api/receipts (PD-191).
 */
#[AsController]
final readonly class ReceiptsController
{
    public function __construct(
        private UploadReceiptHandler $uploadReceipt,
        private GetMyReceiptsHandler $myReceipts,
        private GetSpendingHandler $spending,
        private JoinReceiptHandler $joinReceipt,
    ) {
    }

    /**
     * Optional "?list=<listId>": only the receipts linked to that list of the actor.
     */
    #[Route('/api/receipts', name: 'api_receipts_mine', methods: ['GET'])]
    public function mine(#[CurrentUser] UserInterface $actor, Request $request): JsonResponse
    {
        return new JsonResponse(ReceiptJson::receipts(($this->myReceipts)(new GetMyReceiptsQuery($actor->getUserIdentifier(), self::listOf($request)))));
    }

    /**
     * Multipart: "supermarketId", the "photo" file and an optional "listId" to link it to at once.
     * It answers before the photo is read (PD-65).
     */
    #[Route('/api/receipts', name: 'api_receipts_upload', methods: ['POST'])]
    public function upload(#[CurrentUser] UserInterface $actor, Request $request): JsonResponse
    {
        $listId = $request->request->getString('listId');

        return $this->uploaded($actor, $request, '' === $listId ? null : $listId);
    }

    /**
     * Optional "?list=<listId>": the spending of that list of the actor instead of the personal one.
     */
    #[Route('/api/receipts/spending', name: 'api_receipts_spending', methods: ['GET'], priority: 1)]
    public function spending(#[CurrentUser] UserInterface $actor, Request $request): JsonResponse
    {
        return new JsonResponse(ReceiptJson::spending(($this->spending)(new GetSpendingQuery($actor->getUserIdentifier(), self::listOf($request)))));
    }

    #[Route('/api/receipts/join/{shareToken}', name: 'api_receipts_join', methods: ['POST'], priority: 1)]
    public function join(#[CurrentUser] UserInterface $actor, string $shareToken): JsonResponse
    {
        return new JsonResponse(['id' => ($this->joinReceipt)(new JoinReceiptCommand($actor->getUserIdentifier(), $shareToken))]);
    }

    #[Route('/api/lists/{id}/receipts', name: 'api_lists_receipts_list', methods: ['GET'])]
    public function listReceipts(#[CurrentUser] UserInterface $actor, string $id): JsonResponse
    {
        $receipts = ReceiptJson::receipts(($this->myReceipts)(new GetMyReceiptsQuery($actor->getUserIdentifier(), $id)));

        return new JsonResponse([
            'pending' => array_map(ReceiptJson::withUploader(...), $receipts['pending']),
            'confirmed' => array_map(ReceiptJson::withUploader(...), $receipts['confirmed']),
        ]);
    }

    #[Route('/api/lists/{id}/spending', name: 'api_lists_spending', methods: ['GET'])]
    public function listSpending(#[CurrentUser] UserInterface $actor, string $id): JsonResponse
    {
        return new JsonResponse(ReceiptJson::spending(($this->spending)(new GetSpendingQuery($actor->getUserIdentifier(), $id))));
    }

    #[Route('/api/lists/{id}/receipts', name: 'api_lists_receipts_upload', methods: ['POST'])]
    public function listUpload(#[CurrentUser] UserInterface $actor, string $id, Request $request): JsonResponse
    {
        return $this->uploaded($actor, $request, $id);
    }

    private function uploaded(UserInterface $actor, Request $request, ?string $listId): JsonResponse
    {
        $receiptId = ($this->uploadReceipt)(new UploadReceiptCommand(
            $actor->getUserIdentifier(),
            $request->request->getString('supermarketId'),
            self::photoOf($request),
            $listId,
        ));

        return new JsonResponse(['id' => $receiptId], Response::HTTP_ACCEPTED);
    }

    private static function listOf(Request $request): ?string
    {
        $listId = $request->query->getString('list');

        return '' === $listId ? null : $listId;
    }

    private static function photoOf(Request $request): string
    {
        $photo = $request->files->get('photo');
        if (!$photo instanceof UploadedFile) {
            throw InvalidReceiptRequest::photoNotUploaded();
        }
        if (\in_array($photo->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true)) {
            throw InvalidReceiptPhoto::tooBig(UploadReceiptHandler::MAX_PHOTO_BYTES);
        }
        if (!$photo->isValid()) {
            throw InvalidReceiptRequest::photoNotUploaded();
        }

        $contents = file_get_contents($photo->getPathname());

        return false === $contents ? throw InvalidReceiptRequest::photoNotUploaded() : $contents;
    }
}
