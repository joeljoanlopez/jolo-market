<?php

declare(strict_types=1);

namespace App\Tests\Support\Receipts;

use App\Receipts\Application\ReceiptReadingQueue;
use App\Receipts\Application\ReceiptReadingQueueUnavailable;
use App\Receipts\Domain\ValueObject\ReceiptId;

final class RecordingReceiptReadingQueue implements ReceiptReadingQueue
{
    /** @var list<string> */
    private array $requested = [];

    private bool $failNext = false;

    /**
     * The next request cannot be queued, as when the transport is down.
     */
    public function failNext(): void
    {
        $this->failNext = true;
    }

    public function requestReading(ReceiptId $receiptId): void
    {
        if ($this->failNext) {
            $this->failNext = false;

            throw ReceiptReadingQueueUnavailable::because('the test transport is down');
        }
        $this->requested[] = $receiptId->value();
    }

    /**
     * @return list<string>
     */
    public function requested(): array
    {
        return $this->requested;
    }
}
