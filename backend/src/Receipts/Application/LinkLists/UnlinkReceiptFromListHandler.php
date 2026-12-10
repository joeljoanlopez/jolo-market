<?php

declare(strict_types=1);

namespace App\Receipts\Application\LinkLists;

use App\Receipts\Application\ReceiptUpdater;
use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\Model\ReceiptNotFound;
use App\Receipts\Domain\ValueObject\ListId;
use App\Shared\Domain\ValueObject\InvalidUuid;
use App\Shared\Domain\ValueObject\UserId;

/**
 * PD-183: the owner unlinks the receipt from a list; its members lose it unless they follow it by
 * link. Unlinking a list that is not linked changes nothing.
 */
final readonly class UnlinkReceiptFromListHandler
{
    public function __construct(private ReceiptUpdater $updater)
    {
    }

    public function __invoke(UnlinkReceiptFromListCommand $command): void
    {
        $actor = UserId::fromString($command->actorId);
        $this->updater->update($command->actorId, $command->receiptId, static function (Receipt $receipt) use ($actor, $command): void {
            // Only the owner may learn that a list is not linked (PD-15).
            if (!$receipt->isOwnedBy($actor)) {
                throw ReceiptNotFound::withId($receipt->id()->value());
            }
            try {
                $listId = ListId::fromString($command->listId);
            } catch (InvalidUuid) {
                return;
            }

            $receipt->unlinkFromList($actor, $listId);
        });
    }
}
