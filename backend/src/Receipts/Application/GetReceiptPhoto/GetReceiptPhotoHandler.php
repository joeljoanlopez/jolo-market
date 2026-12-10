<?php

declare(strict_types=1);

namespace App\Receipts\Application\GetReceiptPhoto;

use App\Receipts\Application\ReceiptUpdater;
use App\Receipts\Domain\Model\ReceiptNotFound;
use App\Receipts\Domain\Port\ReceiptPhotoStorage;

/**
 * PD-68, PD-182: the photo, shown next to the receipt only to whoever may see the receipt.
 */
final readonly class GetReceiptPhotoHandler
{
    public function __construct(
        private ReceiptUpdater $updater,
        private ReceiptPhotoStorage $photos,
    ) {
    }

    public function __invoke(GetReceiptPhotoQuery $query): ReceiptPhoto
    {
        $receipt = $this->updater->load($query->actorId, $query->receiptId);
        $contents = $this->photos->read($receipt->id()) ?? throw ReceiptNotFound::withId($query->receiptId);

        return new ReceiptPhoto($contents, $receipt->photoType()->mediaType());
    }
}
