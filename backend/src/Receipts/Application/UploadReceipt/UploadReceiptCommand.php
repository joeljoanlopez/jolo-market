<?php

declare(strict_types=1);

namespace App\Receipts\Application\UploadReceipt;

final readonly class UploadReceiptCommand
{
    /**
     * @param string      $photo  the uploaded bytes
     * @param string|null $listId a list of the actor to link the receipt to at once (PD-189)
     */
    public function __construct(
        public string $actorId,
        public string $supermarketId,
        public string $photo,
        public ?string $listId = null,
    ) {
    }
}
