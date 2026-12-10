<?php

declare(strict_types=1);

namespace App\Receipts\Application\ManageReceipt;

use App\Receipts\Application\ReceiptUpdater;
use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\Model\ReceiptNotFound;
use App\Receipts\Domain\Model\ReceiptRecipientNotFound;
use App\Shared\Domain\ValueObject\InvalidUuid;
use App\Shared\Domain\ValueObject\UserId;

/**
 * PD-184: only the owner removes a recipient, who may follow the receipt again with a valid link.
 */
final readonly class RemoveReceiptRecipientHandler
{
    public function __construct(private ReceiptUpdater $updater)
    {
    }

    public function __invoke(RemoveReceiptRecipientCommand $command): void
    {
        $actor = UserId::fromString($command->actorId);
        $this->updater->update($command->actorId, $command->receiptId, static function (Receipt $receipt) use ($actor, $command): void {
            // A malformed id is an unknown recipient, but only for the owner: anyone else gets the
            // receipt's 404 first (PD-15).
            if (!$receipt->isOwnedBy($actor)) {
                throw ReceiptNotFound::withId($receipt->id()->value());
            }
            try {
                $recipient = UserId::fromString($command->userId);
            } catch (InvalidUuid) {
                throw ReceiptRecipientNotFound::withId($command->userId);
            }

            $receipt->removeRecipient($actor, $recipient);
        });
    }
}
