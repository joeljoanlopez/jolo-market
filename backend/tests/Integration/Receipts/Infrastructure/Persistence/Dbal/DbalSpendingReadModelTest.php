<?php

declare(strict_types=1);

namespace App\Tests\Integration\Receipts\Infrastructure\Persistence\Dbal;

use App\Receipts\Application\GetSpending\SpendingRow;
use App\Receipts\Domain\ValueObject\ListId;
use App\Receipts\Domain\ValueObject\ReceiptId;
use App\Receipts\Domain\ValueObject\ShareToken;
use App\Receipts\Infrastructure\Persistence\Dbal\DbalSpendingReadModel;
use App\Shared\Domain\ValueObject\UserId;
use PHPUnit\Framework\Attributes\Test;

final class DbalSpendingReadModelTest extends ReceiptsDbalTestCase
{
    #[Test]
    public function it_adds_up_the_confirmed_receipts_linked_to_the_list_per_month_and_supermarket(): void
    {
        $this->confirmed(1, '2026-11-02', 1000);
        $this->confirmed(2, '2026-11-30', 250);
        $this->confirmed(3, '2026-11-15', 2000, supermarketId: 'aldi');
        $this->confirmed(4, '2026-12-01', 700);
        $this->confirmed(5, '2026-11-03', 9999, self::OTHER_LIST);
        $this->repository->save(self::uploaded(6));

        self::assertEquals([
            new SpendingRow('2026-11', 'aldi', 2000),
            new SpendingRow('2026-11', 'mercadona', 1250),
            new SpendingRow('2026-12', 'mercadona', 700),
        ], self::sorted($this->readModel()->listTotalsOf(ListId::fromString(self::LIST))));
    }

    #[Test]
    public function the_personal_spending_counts_own_followed_and_list_receipts_once(): void
    {
        $this->confirmed(1, '2026-11-02', 100, null, ownerId: self::JOAN);
        $this->confirmed(2, '2026-11-02', 200, null);
        $followed = $this->load(2);
        $followed->join(UserId::fromString(self::JOAN), new \DateTimeImmutable());
        $this->repository->save($followed);
        $this->confirmed(3, '2026-11-02', 400, self::LIST);
        $this->confirmed(4, '2026-11-02', 800, self::OTHER_LIST);
        $twice = $this->load(4);
        $twice->join(UserId::fromString(self::JOAN), new \DateTimeImmutable());
        $twice->linkToList(UserId::fromString(self::MARIA), ListId::fromString(self::LIST));
        $this->repository->save($twice);
        $this->confirmed(5, '2026-11-02', 1600, null);

        $rows = $this->readModel()->personalTotalsOf(UserId::fromString(self::JOAN), [ListId::fromString(self::LIST)]);

        self::assertEquals([new SpendingRow('2026-11', 'mercadona', 100 + 200 + 400 + 800)], $rows);
        self::assertEquals([new SpendingRow('2026-11', 'mercadona', 100 + 200 + 800)], $this->readModel()->personalTotalsOf(UserId::fromString(self::JOAN), []));
    }

    #[Test]
    public function a_receipt_the_user_owns_a_copy_of_counts_only_through_the_copy(): void
    {
        $this->confirmed(1, '2026-11-02', 1000);
        $copy = $this->load(1)->duplicate(
            ReceiptId::fromString(self::receiptId(2)),
            UserId::fromString(self::JOAN),
            ShareToken::fromString(self::shareToken(2)),
            [],
            new \DateTimeImmutable('2026-11-20 09:00:00', new \DateTimeZone('UTC')),
        );
        $this->repository->save($copy);

        self::assertEquals([new SpendingRow('2026-11', 'mercadona', 1000)], $this->readModel()->personalTotalsOf(UserId::fromString(self::JOAN), [ListId::fromString(self::LIST)]));
        self::assertEquals([new SpendingRow('2026-11', 'mercadona', 1000)], $this->readModel()->personalTotalsOf(UserId::fromString(self::MARIA), [ListId::fromString(self::LIST)]));
    }

    private function readModel(): DbalSpendingReadModel
    {
        return new DbalSpendingReadModel($this->connection);
    }

    /**
     * @param list<SpendingRow> $rows
     *
     * @return list<SpendingRow>
     */
    private static function sorted(array $rows): array
    {
        usort($rows, static fn (SpendingRow $a, SpendingRow $b): int => [$a->month, $a->supermarketId] <=> [$b->month, $b->supermarketId]);

        return $rows;
    }
}
