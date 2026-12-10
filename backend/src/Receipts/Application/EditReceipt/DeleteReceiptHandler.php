<?php

declare(strict_types=1);

namespace App\Receipts\Application\EditReceipt;

use App\Receipts\Application\ReceiptUpdater;
use App\Receipts\Domain\Port\ReceiptPhotoStorage;
use App\Receipts\Domain\Port\ReceiptRepository;
use App\Shared\Domain\ValueObject\UserId;

/**
 * PD-129, PD-184: only the owner deletes a receipt, in any status, with its photo; it disappears
 * for everyone. Anyone else gets a 404.
 */
final readonly class DeleteReceiptHandler
{
    public function __construct(
        private ReceiptUpdater $updater,
        private ReceiptRepository $receipts,
        private ReceiptPhotoStorage $photos,
    ) {
    }

    public function __invoke(DeleteReceiptCommand $command): void
    {
        $receipt = $this->updater->load($command->actorId, $command->receiptId);
        $receipt->delete(UserId::fromString($command->actorId));

        $this->receipts->remove($receipt->id());
        $this->photos->delete($receipt->id());
    }
}
