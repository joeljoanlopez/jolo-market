<?php

declare(strict_types=1);

namespace App\Receipts\Application\ManageReceipt;

use App\Receipts\Application\ReceiptUpdater;
use App\Receipts\Domain\Model\Receipt;
use App\Shared\Domain\ValueObject\UserId;

/**
 * PD-182: a recipient stops following the receipt and may follow it again with the link. A member
 * who reaches it only through a list cannot (PD-183), and neither can the owner.
 */
final readonly class LeaveReceiptHandler
{
    public function __construct(private ReceiptUpdater $updater)
    {
    }

    public function __invoke(LeaveReceiptCommand $command): void
    {
        $actor = UserId::fromString($command->actorId);
        $this->updater->update($command->actorId, $command->receiptId, static function (Receipt $receipt) use ($actor): void {
            $receipt->leave($actor);
        });
    }
}
