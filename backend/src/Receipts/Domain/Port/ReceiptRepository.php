<?php

declare(strict_types=1);

namespace App\Receipts\Domain\Port;

use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\ValueObject\ListId;
use App\Receipts\Domain\ValueObject\ReceiptId;
use App\Receipts\Domain\ValueObject\ShareToken;
use App\Shared\Domain\ValueObject\UserId;

interface ReceiptRepository
{
    /**
     * Inserts a new receipt, or stores the changes of a loaded one with its lines, recipients and
     * linked lists.
     *
     * @throws ReceiptChangedConcurrently when someone else saved or deleted it after it was loaded
     */
    public function save(Receipt $receipt): void;

    /**
     * Deletes the receipt for everyone (PD-184).
     */
    public function remove(ReceiptId $id): void;

    public function findById(ReceiptId $id): ?Receipt;

    public function findByShareToken(ShareToken $shareToken): ?Receipt;

    /**
     * @param list<ListId> $listIds the lists the user owns or has joined
     *
     * @return list<Receipt> the receipts the user owns or follows by link, or that are linked to
     *                       one of the lists, each once, in no particular order (PD-182, PD-183)
     */
    public function findAccessibleBy(UserId $userId, array $listIds): array;

    /**
     * @return list<Receipt> the receipts linked to the list, in no particular order
     */
    public function findLinkedToList(ListId $listId): array;
}
