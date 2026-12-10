<?php

declare(strict_types=1);

namespace App\Receipts\Application\LinkLists;

use App\Receipts\Application\ReceiptIds;
use App\Receipts\Application\ReceiptListNotFound;
use App\Receipts\Application\ReceiptUpdater;
use App\Receipts\Application\UserLists;
use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\Model\ReceiptNotFound;
use App\Receipts\Domain\ValueObject\ListId;
use App\Shared\Domain\ValueObject\UserId;

/**
 * PD-183: the owner links the receipt to a list they own or have joined, so its members get it.
 */
final readonly class LinkReceiptToListHandler
{
    public function __construct(
        private ReceiptUpdater $updater,
        private UserLists $lists,
    ) {
    }

    public function __invoke(LinkReceiptToListCommand $command): void
    {
        $actor = UserId::fromString($command->actorId);
        $this->updater->update($command->actorId, $command->receiptId, function (Receipt $receipt) use ($actor, $command): void {
            // The owner-only check of the receipt comes before the list's (PD-15).
            if (!$receipt->isOwnedBy($actor)) {
                throw ReceiptNotFound::withId($receipt->id()->value());
            }

            $receipt->linkToList($actor, $this->usableList($actor, $command->listId));
        });
    }

    private function usableList(UserId $actor, string $listId): ListId
    {
        $id = ReceiptIds::list($listId);
        if (!$this->lists->canAccess($actor, $id)) {
            throw ReceiptListNotFound::withId($listId);
        }

        return $id;
    }
}
