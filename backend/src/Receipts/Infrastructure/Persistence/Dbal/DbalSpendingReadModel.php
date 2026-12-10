<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure\Persistence\Dbal;

use App\Receipts\Application\GetSpending\SpendingReadModel;
use App\Receipts\Application\GetSpending\SpendingRow;
use App\Receipts\Domain\ValueObject\ListId;
use App\Receipts\Domain\ValueObject\ReceiptStatus;
use App\Shared\Domain\ValueObject\UserId;
use App\Shared\Infrastructure\Persistence\Dbal\BinaryUuid;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Adds up confirmed receipts in SQL. receipt_date is already a day in Europe/Madrid (PD-66, PD-185).
 */
final readonly class DbalSpendingReadModel implements SpendingReadModel
{
    public function __construct(private Connection $connection)
    {
    }

    public function personalTotalsOf(UserId $userId, array $listIds): array
    {
        $user = BinaryUuid::toDatabase($userId->value());
        $accessible = 'SELECT id FROM receipt WHERE owner_id = ? UNION SELECT receipt_id FROM receipt_recipient WHERE user_id = ?';
        $params = [$user, $user];
        $types = [ParameterType::BINARY, ParameterType::BINARY];
        if ([] !== $listIds) {
            $accessible .= ' UNION SELECT receipt_id FROM receipt_list WHERE list_id IN (?)';
            $params[] = array_map(static fn (ListId $id): string => BinaryUuid::toDatabase($id->value()), $listIds);
            $types[] = ArrayParameterType::BINARY;
        }

        // PD-186: a receipt the user owns a copy of is counted through the copy only.
        return $this->totals(
            'id IN ('.$accessible.') AND id NOT IN (SELECT duplicated_from FROM receipt WHERE owner_id = ? AND duplicated_from IS NOT NULL)',
            [...$params, $user],
            [...$types, ParameterType::BINARY],
        );
    }

    public function listTotalsOf(ListId $listId): array
    {
        return $this->totals(
            'id IN (SELECT receipt_id FROM receipt_list WHERE list_id = ?)',
            [BinaryUuid::toDatabase($listId->value())],
            [ParameterType::BINARY],
        );
    }

    /**
     * @param string                                 $receipts the condition on receipt that picks the receipts
     * @param list<mixed>                            $params   of the condition
     * @param list<ParameterType|ArrayParameterType> $types    of the condition
     *
     * @return list<SpendingRow>
     */
    private function totals(string $receipts, array $params, array $types): array
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT DATE_FORMAT(receipt_date, '%Y-%m') AS month, supermarket_id, SUM(total_cents) AS total_cents
             FROM receipt
             WHERE status = ? AND receipt_date IS NOT NULL AND total_cents IS NOT NULL AND ".$receipts.'
             GROUP BY month, supermarket_id',
            [ReceiptStatus::CONFIRMED->value, ...$params],
            [ParameterType::STRING, ...$types],
        );

        return array_map(static fn (array $row): SpendingRow => new SpendingRow(
            DbalValue::string($row['month']),
            DbalValue::string($row['supermarket_id']),
            DbalValue::int($row['total_cents']),
        ), $rows);
    }
}
