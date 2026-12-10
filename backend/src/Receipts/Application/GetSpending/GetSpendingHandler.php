<?php

declare(strict_types=1);

namespace App\Receipts\Application\GetSpending;

use App\Receipts\Application\ReceiptIds;
use App\Receipts\Application\ReceiptListNotFound;
use App\Receipts\Application\ReceiptSupermarkets;
use App\Receipts\Application\UserList;
use App\Receipts\Application\UserLists;
use App\Receipts\Domain\ValueObject\ListId;
use App\Receipts\Domain\ValueObject\SupermarketId;
use App\Shared\Domain\ValueObject\UserId;

/**
 * PD-185: what the actor spent, or one of their lists, per month of the receipt date (a day in
 * Europe/Madrid), newest month first, with its breakdown per supermarket. Only confirmed receipts
 * count.
 */
final readonly class GetSpendingHandler
{
    public function __construct(
        private UserLists $lists,
        private SpendingReadModel $spending,
        private ReceiptSupermarkets $supermarkets,
    ) {
    }

    /**
     * @return list<MonthlySpending>
     */
    public function __invoke(GetSpendingQuery $query): array
    {
        $actor = UserId::fromString($query->actorId);
        if (null === $query->listId) {
            $listIds = array_map(static fn (UserList $list): ListId => ListId::fromString($list->id), $this->lists->listsOf($actor));
            $rows = $this->spending->personalTotalsOf($actor, $listIds);
        } else {
            $listId = ReceiptIds::list($query->listId);
            if (!$this->lists->canAccess($actor, $listId)) {
                throw ReceiptListNotFound::withId($query->listId);
            }
            $rows = $this->spending->listTotalsOf($listId);
        }
        if ([] === $rows) {
            return [];
        }
        $ids = [];
        foreach ($rows as $row) {
            $ids[$row->supermarketId] = SupermarketId::fromString($row->supermarketId);
        }
        $names = $this->supermarkets->namesOf(array_values($ids));

        /** @var array<string, list<SupermarketSpending>> $byMonth */
        $byMonth = [];
        foreach ($rows as $row) {
            $byMonth[$row->month][] = new SupermarketSpending($row->supermarketId, $names[$row->supermarketId] ?? $row->supermarketId, $row->totalCents);
        }
        krsort($byMonth, \SORT_STRING);

        $months = [];
        foreach ($byMonth as $month => $supermarkets) {
            usort($supermarkets, static fn (SupermarketSpending $a, SupermarketSpending $b): int => [$a->supermarketName, $a->supermarketId] <=> [$b->supermarketName, $b->supermarketId]);
            $total = array_sum(array_map(static fn (SupermarketSpending $spending): int => $spending->totalCents, $supermarkets));
            $months[] = new MonthlySpending((string) $month, $total, $supermarkets);
        }

        return $months;
    }
}
