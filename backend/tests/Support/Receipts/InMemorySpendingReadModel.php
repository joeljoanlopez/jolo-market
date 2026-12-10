<?php

declare(strict_types=1);

namespace App\Tests\Support\Receipts;

use App\Receipts\Application\GetSpending\SpendingReadModel;
use App\Receipts\Application\GetSpending\SpendingRow;
use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\ValueObject\ListId;
use App\Shared\Domain\ValueObject\UserId;

/**
 * Adds up the confirmed receipts kept by the in-memory repository, like the SQL read model.
 */
final readonly class InMemorySpendingReadModel implements SpendingReadModel
{
    public function __construct(private InMemoryReceiptRepository $receipts)
    {
    }

    public function personalTotalsOf(UserId $userId, array $listIds): array
    {
        $copied = [];
        foreach ($this->receipts->all() as $receipt) {
            $source = $receipt->duplicatedFrom();
            if (null !== $source && $receipt->isOwnedBy($userId)) {
                $copied[] = $source->value();
            }
        }

        return self::totalsOf(array_filter(
            $this->receipts->findAccessibleBy($userId, $listIds),
            static fn (Receipt $receipt): bool => !\in_array($receipt->id()->value(), $copied, true),
        ));
    }

    public function listTotalsOf(ListId $listId): array
    {
        return self::totalsOf($this->receipts->findLinkedToList($listId));
    }

    /**
     * @param array<Receipt> $receipts
     *
     * @return list<SpendingRow>
     */
    private static function totalsOf(array $receipts): array
    {
        $totals = [];
        foreach ($receipts as $receipt) {
            $date = $receipt->date();
            $total = $receipt->total();
            if (!$receipt->isConfirmed() || null === $date || null === $total) {
                continue;
            }
            $key = $date->month().'|'.$receipt->supermarketId()->value();
            $totals[$key] = ($totals[$key] ?? 0) + $total->cents();
        }

        $rows = [];
        foreach ($totals as $key => $cents) {
            [$month, $supermarketId] = explode('|', $key);
            $rows[] = new SpendingRow($month, $supermarketId, $cents);
        }

        return $rows;
    }
}
