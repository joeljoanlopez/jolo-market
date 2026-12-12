<?php

declare(strict_types=1);

namespace App\Tests\Support\Receipts;

use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\Port\ReceiptChangedConcurrently;
use App\Receipts\Domain\Port\ReceiptRepository;
use App\Receipts\Domain\ValueObject\ListId;
use App\Receipts\Domain\ValueObject\ReceiptId;
use App\Receipts\Domain\ValueObject\ShareToken;
use App\Shared\Domain\ValueObject\UserId;

/**
 * Keeps copies, like database rows, and checks the loaded version on save like the DBAL adapter.
 * beforeNextSave() simulates another request saving or deleting in between.
 */
final class InMemoryReceiptRepository implements ReceiptRepository
{
    /** @var array<string, Receipt> */
    private array $receipts = [];

    /** @var (callable(self): void)|null */
    private $beforeNextSave;

    /**
     * @param callable(self): void $concurrentChange
     */
    public function beforeNextSave(callable $concurrentChange): void
    {
        $this->beforeNextSave = $concurrentChange;
    }

    public function save(Receipt $receipt): void
    {
        $concurrentChange = $this->beforeNextSave;
        $this->beforeNextSave = null;
        if (null !== $concurrentChange) {
            $concurrentChange($this);
        }

        $storedVersion = ($this->receipts[$receipt->id()->value()] ?? null)?->version() ?? 0;
        if ($storedVersion !== $receipt->loadedVersion()) {
            throw ReceiptChangedConcurrently::withId($receipt->id()->value());
        }

        $copy = clone $receipt;
        $this->receipts[$receipt->id()->value()] = Receipt::reconstitute(
            $copy->id(),
            $copy->ownerId(),
            $copy->supermarketId(),
            $copy->photoType(),
            $copy->uploadedAt(),
            $copy->shareToken(),
            $copy->recipients(),
            $copy->linkedListIds(),
            $copy->duplicatedFrom(),
            $copy->status(),
            $copy->readBy(),
            $copy->date(),
            $copy->total(),
            $copy->lines(),
            $copy->version(),
            $copy->lastRereadFailed(),
        );
    }

    public function remove(ReceiptId $id): void
    {
        unset($this->receipts[$id->value()]);
    }

    public function findById(ReceiptId $id): ?Receipt
    {
        $receipt = $this->receipts[$id->value()] ?? null;

        return null === $receipt ? null : clone $receipt;
    }

    public function findByShareToken(ShareToken $shareToken): ?Receipt
    {
        foreach ($this->receipts as $receipt) {
            if ($receipt->shareToken()->equals($shareToken)) {
                return clone $receipt;
            }
        }

        return null;
    }

    public function findAccessibleBy(UserId $userId, array $listIds): array
    {
        return $this->where(static function (Receipt $receipt) use ($userId, $listIds): bool {
            if ($receipt->isOwnedBy($userId) || $receipt->isFollowedBy($userId)) {
                return true;
            }
            foreach ($listIds as $listId) {
                if ($receipt->isLinkedTo($listId)) {
                    return true;
                }
            }

            return false;
        });
    }

    public function findLinkedToList(ListId $listId): array
    {
        return $this->where(static fn (Receipt $receipt): bool => $receipt->isLinkedTo($listId));
    }

    /**
     * @return list<Receipt> every stored receipt, for the in-memory read models
     */
    public function all(): array
    {
        return $this->where(static fn (): bool => true);
    }

    public function count(): int
    {
        return \count($this->receipts);
    }

    /**
     * @param callable(Receipt): bool $matches
     *
     * @return list<Receipt>
     */
    private function where(callable $matches): array
    {
        $found = [];
        foreach ($this->receipts as $receipt) {
            if ($matches($receipt)) {
                $found[] = clone $receipt;
            }
        }

        return $found;
    }
}
