<?php

declare(strict_types=1);

namespace App\Receipts\Application\GetSpending;

use App\Receipts\Domain\ValueObject\ListId;
use App\Shared\Domain\ValueObject\UserId;

/**
 * Totals of confirmed receipts per month of the receipt date and supermarket (PD-185).
 */
interface SpendingReadModel
{
    /**
     * The personal spending: the confirmed receipts the user owns or follows by link, or that are
     * linked to one of their lists, each counted once, except a receipt the user owns a copy of
     * (PD-186).
     *
     * @param list<ListId> $listIds the lists the user owns or has joined
     *
     * @return list<SpendingRow> in no particular order
     */
    public function personalTotalsOf(UserId $userId, array $listIds): array;

    /**
     * The confirmed receipts linked to the list.
     *
     * @return list<SpendingRow> in no particular order
     */
    public function listTotalsOf(ListId $listId): array;
}
