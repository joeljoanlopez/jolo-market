<?php

declare(strict_types=1);

namespace App\Receipts\Application\GetMyReceipts;

use App\Receipts\Application\GetReceipt\ReceiptUserView;
use App\Receipts\Application\UserList;

/**
 * $lists are the viewer's lists the receipt is linked to: for the owner, every linked list they
 * are in; for anyone else, the lists through which it arrives (PD-190).
 */
final readonly class ReceiptSummary
{
    /**
     * @param 'reading'|'draft'|'confirmed' $status
     * @param string|null                   $date       "YYYY-MM-DD"
     * @param string                        $uploadedAt ISO 8601
     * @param list<UserList>                $lists
     */
    public function __construct(
        public string $id,
        public string $status,
        public string $supermarketId,
        public string $supermarketName,
        public ?string $date,
        public ?int $totalCents,
        public ReceiptUserView $owner,
        public string $uploadedAt,
        public array $lists,
    ) {
    }
}
