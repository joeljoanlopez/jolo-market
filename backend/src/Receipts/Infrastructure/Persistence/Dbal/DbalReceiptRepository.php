<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure\Persistence\Dbal;

use App\Receipts\Domain\Model\LineKind;
use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\Model\ReceiptLine;
use App\Receipts\Domain\Model\Recipient;
use App\Receipts\Domain\Port\ReceiptChangedConcurrently;
use App\Receipts\Domain\Port\ReceiptRepository;
use App\Receipts\Domain\ValueObject\LineQuantity;
use App\Receipts\Domain\ValueObject\LineText;
use App\Receipts\Domain\ValueObject\ListId;
use App\Receipts\Domain\ValueObject\PhotoType;
use App\Receipts\Domain\ValueObject\ProductId;
use App\Receipts\Domain\ValueObject\QuantityUnit;
use App\Receipts\Domain\ValueObject\ReadBy;
use App\Receipts\Domain\ValueObject\ReceiptDate;
use App\Receipts\Domain\ValueObject\ReceiptId;
use App\Receipts\Domain\ValueObject\ReceiptLineId;
use App\Receipts\Domain\ValueObject\ReceiptStatus;
use App\Receipts\Domain\ValueObject\ShareToken;
use App\Receipts\Domain\ValueObject\SupermarketId;
use App\Shared\Domain\ValueObject\Money;
use App\Shared\Domain\ValueObject\UserId;
use App\Shared\Infrastructure\Persistence\Dbal\BinaryUuid;
use App\Shared\Infrastructure\Persistence\Dbal\DbalDateTime;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Stores the aggregate in receipt, receipt_line, receipt_recipient and receipt_list. Saving a
 * loaded receipt updates its row only while the stored version is still the loaded one, so an edit
 * never brings back a receipt that was deleted meanwhile (PD-129), then rewrites its lines,
 * recipients and links in the same transaction.
 */
final readonly class DbalReceiptRepository implements ReceiptRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function save(Receipt $receipt): void
    {
        $this->connection->transactional(function (Connection $connection) use ($receipt): void {
            $id = BinaryUuid::toDatabase($receipt->id()->value());
            $mutable = [
                'share_token' => $receipt->shareToken()->value(),
                'status' => $receipt->status()->value,
                'read_by' => $receipt->readBy()?->value,
                'receipt_date' => $receipt->date()?->value(),
                'total_cents' => $receipt->total()?->cents(),
                'last_reread_failed' => $receipt->lastRereadFailed() ? 1 : 0,
                'version' => $receipt->version(),
            ];

            if (0 === $receipt->loadedVersion()) {
                $duplicatedFrom = $receipt->duplicatedFrom();
                $connection->insert(
                    'receipt',
                    [
                        'id' => $id,
                        'owner_id' => BinaryUuid::toDatabase($receipt->ownerId()->value()),
                        'duplicated_from' => null === $duplicatedFrom ? null : BinaryUuid::toDatabase($duplicatedFrom->value()),
                        'supermarket_id' => $receipt->supermarketId()->value(),
                        'photo_type' => $receipt->photoType()->value,
                        'uploaded_at' => DbalDateTime::toDatabase($receipt->uploadedAt()),
                        ...$mutable,
                    ],
                    ['id' => ParameterType::BINARY, 'owner_id' => ParameterType::BINARY, 'duplicated_from' => ParameterType::BINARY, 'version' => ParameterType::INTEGER],
                );
            } else {
                $updated = $connection->update(
                    'receipt',
                    $mutable,
                    ['id' => $id, 'version' => $receipt->loadedVersion()],
                    ['id' => ParameterType::BINARY, 'version' => ParameterType::INTEGER],
                );
                if (1 !== (int) $updated) {
                    throw ReceiptChangedConcurrently::withId($receipt->id()->value());
                }
                foreach (['receipt_line', 'receipt_recipient', 'receipt_list'] as $table) {
                    $connection->delete($table, ['receipt_id' => $id], ['receipt_id' => ParameterType::BINARY]);
                }
            }

            foreach ($receipt->lines() as $position => $line) {
                $this->insertLine($connection, $id, $position, $line);
            }
            foreach ($receipt->recipients() as $recipient) {
                $connection->insert(
                    'receipt_recipient',
                    ['receipt_id' => $id, 'user_id' => BinaryUuid::toDatabase($recipient->userId->value()), 'joined_at' => DbalDateTime::toDatabase($recipient->joinedAt)],
                    ['receipt_id' => ParameterType::BINARY, 'user_id' => ParameterType::BINARY],
                );
            }
            foreach ($receipt->linkedListIds() as $position => $listId) {
                $connection->insert(
                    'receipt_list',
                    ['receipt_id' => $id, 'list_id' => BinaryUuid::toDatabase($listId->value()), 'position' => $position],
                    ['receipt_id' => ParameterType::BINARY, 'list_id' => ParameterType::BINARY, 'position' => ParameterType::INTEGER],
                );
            }
        });
    }

    public function remove(ReceiptId $id): void
    {
        // Its lines, recipients and links go with it (ON DELETE CASCADE); its copies forget it (SET NULL).
        $this->connection->delete('receipt', ['id' => BinaryUuid::toDatabase($id->value())], ['id' => ParameterType::BINARY]);
    }

    public function findById(ReceiptId $id): ?Receipt
    {
        return $this->findWhere('id = ?', BinaryUuid::toDatabase($id->value()))[0] ?? null;
    }

    public function findByShareToken(ShareToken $shareToken): ?Receipt
    {
        // share_token is ascii_bin, so the comparison is case-sensitive.
        return $this->findWhere('share_token = ?', $shareToken->value(), ParameterType::STRING)[0] ?? null;
    }

    public function findAccessibleBy(UserId $userId, array $listIds): array
    {
        $user = BinaryUuid::toDatabase($userId->value());
        $sql = 'SELECT id FROM receipt WHERE owner_id = ? UNION SELECT receipt_id FROM receipt_recipient WHERE user_id = ?';
        $params = [$user, $user];
        $types = [ParameterType::BINARY, ParameterType::BINARY];
        if ([] !== $listIds) {
            $sql .= ' UNION SELECT receipt_id FROM receipt_list WHERE list_id IN (?)';
            $params[] = array_map(static fn (ListId $id): string => BinaryUuid::toDatabase($id->value()), $listIds);
            $types[] = ArrayParameterType::BINARY;
        }

        return $this->findAll($this->connection->fetchFirstColumn($sql, $params, $types));
    }

    public function findLinkedToList(ListId $listId): array
    {
        return $this->findAll($this->connection->fetchFirstColumn(
            'SELECT receipt_id FROM receipt_list WHERE list_id = ?',
            [BinaryUuid::toDatabase($listId->value())],
            [ParameterType::BINARY],
        ));
    }

    /**
     * @param list<mixed> $ids binary ids
     *
     * @return list<Receipt>
     */
    private function findAll(array $ids): array
    {
        $receipts = [];
        foreach ($ids as $id) {
            $receipt = $this->findWhere('id = ?', DbalValue::string($id))[0] ?? null;
            if (null !== $receipt) {
                $receipts[] = $receipt;
            }
        }

        return $receipts;
    }

    private function insertLine(Connection $connection, string $receiptId, int $position, ReceiptLine $line): void
    {
        $linked = $line->linkedProductId();
        $suggested = $line->suggestedProductId();
        $connection->insert(
            'receipt_line',
            [
                'id' => BinaryUuid::toDatabase($line->id()->value()),
                'receipt_id' => $receiptId,
                'position' => $position,
                'kind' => $line->kind()->value,
                'text' => $line->text()->value(),
                'quantity_unit' => $line->quantity()?->unit()->value,
                'quantity' => $line->quantity()?->value(),
                'amount_cents' => $line->amount()->cents(),
                'linked_product_id' => null === $linked ? null : BinaryUuid::toDatabase($linked->value()),
                'suggested_product_id' => null === $suggested ? null : BinaryUuid::toDatabase($suggested->value()),
            ],
            [
                'id' => ParameterType::BINARY,
                'receipt_id' => ParameterType::BINARY,
                'position' => ParameterType::INTEGER,
                'linked_product_id' => ParameterType::BINARY,
                'suggested_product_id' => ParameterType::BINARY,
            ],
        );
    }

    /**
     * @return list<Receipt>
     */
    private function findWhere(string $condition, string $value, ParameterType $type = ParameterType::BINARY): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, owner_id, share_token, duplicated_from, supermarket_id, photo_type, uploaded_at, status, read_by, receipt_date, total_cents, last_reread_failed, version
             FROM receipt WHERE '.$condition,
            [$value],
            [$type],
        );

        return array_map(fn (array $row): Receipt => $this->receiptFrom($row), $rows);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function receiptFrom(array $row): Receipt
    {
        $id = DbalValue::string($row['id']);
        $readBy = DbalValue::nullableString($row['read_by']);
        $date = DbalValue::nullableString($row['receipt_date']);
        $total = DbalValue::nullableInt($row['total_cents']);
        $duplicatedFrom = DbalValue::nullableString($row['duplicated_from']);

        return Receipt::reconstitute(
            ReceiptId::fromString(BinaryUuid::fromDatabase($id)),
            UserId::fromString(BinaryUuid::fromDatabase(DbalValue::string($row['owner_id']))),
            SupermarketId::fromString(DbalValue::string($row['supermarket_id'])),
            PhotoType::from(DbalValue::string($row['photo_type'])),
            DbalDateTime::fromDatabase(DbalValue::string($row['uploaded_at'])),
            ShareToken::fromString(DbalValue::string($row['share_token'])),
            $this->recipientsOf($id),
            $this->linkedListsOf($id),
            null === $duplicatedFrom ? null : ReceiptId::fromString(BinaryUuid::fromDatabase($duplicatedFrom)),
            ReceiptStatus::from(DbalValue::string($row['status'])),
            null === $readBy ? null : ReadBy::from($readBy),
            null === $date ? null : ReceiptDate::fromString($date),
            null === $total ? null : Money::eur($total),
            $this->linesOf($id),
            DbalValue::int($row['version']),
            1 === DbalValue::int($row['last_reread_failed']),
        );
    }

    /**
     * @return list<Recipient>
     */
    private function recipientsOf(string $receiptId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT user_id, joined_at FROM receipt_recipient WHERE receipt_id = ? ORDER BY joined_at, user_id',
            [$receiptId],
            [ParameterType::BINARY],
        );

        return array_map(
            static fn (array $row): Recipient => new Recipient(
                UserId::fromString(BinaryUuid::fromDatabase(DbalValue::string($row['user_id']))),
                DbalDateTime::fromDatabase(DbalValue::string($row['joined_at'])),
            ),
            $rows,
        );
    }

    /**
     * @return list<ListId>
     */
    private function linkedListsOf(string $receiptId): array
    {
        $ids = $this->connection->fetchFirstColumn(
            'SELECT list_id FROM receipt_list WHERE receipt_id = ? ORDER BY position',
            [$receiptId],
            [ParameterType::BINARY],
        );

        return array_map(static fn (mixed $id): ListId => ListId::fromString(BinaryUuid::fromDatabase(DbalValue::string($id))), $ids);
    }

    /**
     * @return list<ReceiptLine>
     */
    private function linesOf(string $receiptId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, kind, text, quantity_unit, quantity, amount_cents, linked_product_id, suggested_product_id
             FROM receipt_line WHERE receipt_id = ? ORDER BY position',
            [$receiptId],
            [ParameterType::BINARY],
        );

        return array_map(static function (array $row): ReceiptLine {
            $unit = DbalValue::nullableString($row['quantity_unit']);
            $quantity = DbalValue::nullableInt($row['quantity']);
            $linked = DbalValue::nullableString($row['linked_product_id']);
            $suggested = DbalValue::nullableString($row['suggested_product_id']);

            return ReceiptLine::reconstitute(
                ReceiptLineId::fromString(BinaryUuid::fromDatabase(DbalValue::string($row['id']))),
                LineKind::from(DbalValue::string($row['kind'])),
                LineText::fromString(DbalValue::string($row['text'])),
                null === $unit || null === $quantity ? null : LineQuantity::of(QuantityUnit::from($unit), $quantity),
                Money::eur(DbalValue::int($row['amount_cents'])),
                null === $linked ? null : ProductId::fromString(BinaryUuid::fromDatabase($linked)),
                null === $suggested ? null : ProductId::fromString(BinaryUuid::fromDatabase($suggested)),
            );
        }, $rows);
    }
}
