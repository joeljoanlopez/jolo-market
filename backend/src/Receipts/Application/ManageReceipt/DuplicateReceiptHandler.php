<?php

declare(strict_types=1);

namespace App\Receipts\Application\ManageReceipt;

use App\Receipts\Application\ReceiptUpdater;
use App\Receipts\Domain\Port\ReceiptPhotoStorage;
use App\Receipts\Domain\Port\ReceiptRepository;
use App\Receipts\Domain\Port\ShareTokenGenerator;
use App\Receipts\Domain\ValueObject\ReceiptId;
use App\Receipts\Domain\ValueObject\ReceiptLineId;
use App\Shared\Domain\Clock;
use App\Shared\Domain\IdGenerator;
use App\Shared\Domain\ValueObject\UserId;

/**
 * PD-186: anyone who can see the receipt copies it, with a copy of its photo, into a receipt of
 * their own, not shared and not linked. The original does not change. A receipt still being read
 * cannot be copied.
 */
final readonly class DuplicateReceiptHandler
{
    public function __construct(
        private ReceiptUpdater $updater,
        private ReceiptRepository $receipts,
        private ReceiptPhotoStorage $photos,
        private ShareTokenGenerator $tokens,
        private IdGenerator $ids,
        private Clock $clock,
    ) {
    }

    /**
     * @return string the id of the copy
     */
    public function __invoke(DuplicateReceiptCommand $command): string
    {
        $receipt = $this->updater->load($command->actorId, $command->receiptId);
        $copy = $receipt->duplicate(
            ReceiptId::fromString($this->ids->generate()->value()),
            UserId::fromString($command->actorId),
            $this->tokens->generate(),
            array_map(fn (): ReceiptLineId => ReceiptLineId::fromString($this->ids->generate()->value()), $receipt->lines()),
            $this->clock->now(),
        );

        // The photo first, so a saved copy always has one.
        $this->photos->copy($receipt->id(), $copy->id());
        $this->receipts->save($copy);

        return $copy->id()->value();
    }
}
