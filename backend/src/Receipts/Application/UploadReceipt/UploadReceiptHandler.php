<?php

declare(strict_types=1);

namespace App\Receipts\Application\UploadReceipt;

use App\Receipts\Application\ReceiptIds;
use App\Receipts\Application\ReceiptListNotFound;
use App\Receipts\Application\ReceiptReadingQueue;
use App\Receipts\Application\ReceiptSupermarkets;
use App\Receipts\Application\UserLists;
use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\Port\ReceiptPhotoStorage;
use App\Receipts\Domain\Port\ReceiptRepository;
use App\Receipts\Domain\Port\ShareTokenGenerator;
use App\Receipts\Domain\ValueObject\InvalidSupermarketId;
use App\Receipts\Domain\ValueObject\ListId;
use App\Receipts\Domain\ValueObject\PhotoType;
use App\Receipts\Domain\ValueObject\ReceiptId;
use App\Receipts\Domain\ValueObject\SupermarketId;
use App\Shared\Domain\Clock;
use App\Shared\Domain\IdGenerator;
use App\Shared\Domain\ValueObject\UserId;

/**
 * PD-64, PD-65, PD-68, PD-182: any user uploads the photo of a receipt of an enabled supermarket and
 * owns it. It is stored, the receipt is saved as reading and the worker is asked to read it, so this
 * answers at once. Uploaded with a list the actor is in, it is linked to that list at once (PD-189).
 */
final readonly class UploadReceiptHandler
{
    public const int MAX_PHOTO_BYTES = 10 * 1024 * 1024;

    public function __construct(
        private UserLists $lists,
        private ReceiptSupermarkets $supermarkets,
        private ReceiptRepository $receipts,
        private ReceiptPhotoStorage $photos,
        private ReceiptReadingQueue $queue,
        private ShareTokenGenerator $tokens,
        private IdGenerator $ids,
        private Clock $clock,
    ) {
    }

    /**
     * @return string the new receipt id
     */
    public function __invoke(UploadReceiptCommand $command): string
    {
        $actorId = UserId::fromString($command->actorId);
        $listId = null === $command->listId ? null : $this->usableList($actorId, $command->listId);

        $supermarketId = $this->enabledSupermarket($command->supermarketId);
        if (\strlen($command->photo) > self::MAX_PHOTO_BYTES) {
            throw InvalidReceiptPhoto::tooBig(self::MAX_PHOTO_BYTES);
        }
        $photoType = PhotoType::detect($command->photo) ?? throw InvalidReceiptPhoto::notAnImage();

        $receipt = Receipt::upload(ReceiptId::fromString($this->ids->generate()->value()), $actorId, $supermarketId, $photoType, $this->tokens->generate(), $this->clock->now());
        if (null !== $listId) {
            $receipt->linkToList($actorId, $listId);
        }
        $this->photos->store($receipt->id(), $command->photo);
        $this->receipts->save($receipt);
        $this->queue->requestReading($receipt->id());

        return $receipt->id()->value();
    }

    private function usableList(UserId $actorId, string $listId): ListId
    {
        $id = ReceiptIds::list($listId);
        if (!$this->lists->canAccess($actorId, $id)) {
            throw ReceiptListNotFound::withId($listId);
        }

        return $id;
    }

    private function enabledSupermarket(string $supermarketId): SupermarketId
    {
        try {
            $id = SupermarketId::fromString($supermarketId);
        } catch (InvalidSupermarketId) {
            throw SupermarketNotEnabled::withId($supermarketId);
        }
        if (!$this->supermarkets->isEnabled($id)) {
            throw SupermarketNotEnabled::withId($supermarketId);
        }

        return $id;
    }
}
