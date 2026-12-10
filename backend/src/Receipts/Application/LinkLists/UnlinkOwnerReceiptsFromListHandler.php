<?php

declare(strict_types=1);

namespace App\Receipts\Application\LinkLists;

use App\Receipts\Application\ReceiptUpdater;
use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\Model\ReceiptNotFound;
use App\Receipts\Domain\Port\ReceiptRepository;
use App\Receipts\Domain\ValueObject\ListId;
use App\Shared\Domain\ValueObject\InvalidUuid;
use App\Shared\Domain\ValueObject\UserId;

/**
 * PD-183: when a user leaves a list or is removed from it, the receipts they own are unlinked from
 * that list (as PD-170 for recipes). Receipts of other owners stay linked. Running it again is safe.
 */
final readonly class UnlinkOwnerReceiptsFromListHandler
{
    public function __construct(
        private ReceiptUpdater $updater,
        private ReceiptRepository $receipts,
    ) {
    }

    public function __invoke(UnlinkOwnerReceiptsFromListCommand $command): void
    {
        try {
            $listId = ListId::fromString($command->listId);
            $owner = UserId::fromString($command->userId);
        } catch (InvalidUuid) {
            return;
        }

        foreach ($this->receipts->findLinkedToList($listId) as $receipt) {
            if (!$receipt->isOwnedBy($owner)) {
                continue;
            }

            try {
                $this->updater->updateLoaded(
                    fn (): Receipt => $this->updater->find($receipt->id()->value()),
                    static function (Receipt $receipt) use ($listId): void {
                        $receipt->forgetList($listId);
                    },
                );
            } catch (ReceiptNotFound) {
                // Deleted meanwhile: nothing left to unlink.
            }
        }
    }
}
