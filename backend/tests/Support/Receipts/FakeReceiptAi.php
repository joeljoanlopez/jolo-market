<?php

declare(strict_types=1);

namespace App\Tests\Support\Receipts;

use App\Receipts\Application\ReadReceipt\ReadReceiptData;
use App\Receipts\Domain\ValueObject\SupermarketId;
use App\Receipts\Infrastructure\Reading\Ai\ReceiptAi;

/**
 * Answers what the test says (null is a failure).
 */
final class FakeReceiptAi implements ReceiptAi
{
    public private(set) int $reads = 0;

    public function __construct(private readonly bool $configured, private readonly ?ReadReceiptData $answer = null)
    {
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function read(string $photo, SupermarketId $supermarketId): ?ReadReceiptData
    {
        ++$this->reads;

        return $this->answer;
    }
}
