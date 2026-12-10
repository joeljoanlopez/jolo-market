<?php

declare(strict_types=1);

namespace App\Receipts\Application\LinkLists;

use App\Receipts\Application\ReceiptUpdater;
use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\Model\ReceiptNotFound;
use App\Receipts\Domain\Port\ReceiptRepository;
use App\Receipts\Domain\ValueObject\ListId;
use App\Shared\Domain\ValueObject\InvalidUuid;

/**
 * PD-183: when a list is deleted, its receipts are unlinked from it, not deleted. Running it again
 * is safe.
 */
final readonly class RemoveReceiptLinksOfListHandler
{
    public function __construct(
        private ReceiptUpdater $updater,
        private ReceiptRepository $receipts,
    ) {
    }

    public function __invoke(RemoveReceiptLinksOfListCommand $command): void
    {
        try {
            $listId = ListId::fromString($command->listId);
        } catch (InvalidUuid) {
            return;
        }

        foreach ($this->receipts->findLinkedToList($listId) as $receipt) {
            $this->forget($receipt->id()->value(), $listId);
        }
    }

    private function forget(string $receiptId, ListId $listId): void
    {
        try {
            $this->updater->updateLoaded(
                fn (): Receipt => $this->updater->find($receiptId),
                static function (Receipt $receipt) use ($listId): void {
                    $receipt->forgetList($listId);
                },
            );
        } catch (ReceiptNotFound) {
            // Deleted meanwhile: nothing left to unlink.
        }
    }
}
