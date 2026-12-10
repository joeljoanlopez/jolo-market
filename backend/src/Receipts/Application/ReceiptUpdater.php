<?php

declare(strict_types=1);

namespace App\Receipts\Application;

use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\Model\ReceiptLineNotFound;
use App\Receipts\Domain\Model\ReceiptNotFound;
use App\Receipts\Domain\Port\ReceiptChangedConcurrently;
use App\Receipts\Domain\Port\ReceiptRepository;
use App\Receipts\Domain\ValueObject\ReceiptId;
use App\Receipts\Domain\ValueObject\ReceiptLineId;
use App\Shared\Domain\ValueObject\InvalidUuid;
use App\Shared\Domain\ValueObject\UserId;

/**
 * Loads a receipt the actor may see (PD-182 to PD-184), applies one edit and saves it. When someone
 * else saved it first, the edit runs again on a fresh copy, like list edits (PD-43).
 */
final readonly class ReceiptUpdater
{
    public const int MAX_ATTEMPTS = 5;

    public function __construct(
        private ReceiptAccess $access,
        private ReceiptRepository $receipts,
    ) {
    }

    /**
     * @throws ReceiptNotFound when the receipt is unknown or malformed, or the actor may not see it
     */
    public function load(string $actorId, string $receiptId): Receipt
    {
        $receipt = $this->find($receiptId);
        $this->access->assertCanSee($receipt, UserId::fromString($actorId));

        return $receipt;
    }

    /**
     * @template T
     *
     * @param callable(Receipt): T $change
     *
     * @return T
     */
    public function update(string $actorId, string $receiptId, callable $change): mixed
    {
        return $this->updateLoaded(fn (): Receipt => $this->load($actorId, $receiptId), $change);
    }

    /**
     * @template T
     *
     * @param callable():        Receipt $load   runs again on every attempt
     * @param callable(Receipt): T       $change
     *
     * @return T
     */
    public function updateLoaded(callable $load, callable $change): mixed
    {
        for ($attempt = 1;; ++$attempt) {
            $receipt = $load();
            $result = $change($receipt);
            if (!$receipt->hasUnsavedChanges()) {
                return $result;
            }

            try {
                $this->receipts->save($receipt);

                return $result;
            } catch (ReceiptChangedConcurrently $changed) {
                if ($attempt >= self::MAX_ATTEMPTS) {
                    throw $changed;
                }
            }
        }
    }

    /**
     * Without any access check: only for the actions of nobody, such as a list that was deleted.
     */
    public function find(string $receiptId): Receipt
    {
        try {
            $id = ReceiptId::fromString($receiptId);
        } catch (InvalidUuid) {
            throw ReceiptNotFound::withId($receiptId);
        }

        return $this->receipts->findById($id) ?? throw ReceiptNotFound::withId($receiptId);
    }

    public static function lineId(string $lineId): ReceiptLineId
    {
        try {
            return ReceiptLineId::fromString($lineId);
        } catch (InvalidUuid) {
            throw ReceiptLineNotFound::withId($lineId);
        }
    }
}
