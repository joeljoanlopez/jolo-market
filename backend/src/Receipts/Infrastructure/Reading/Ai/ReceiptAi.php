<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure\Reading\Ai;

use App\Receipts\Application\ReadReceipt\ReadReceiptData;
use App\Receipts\Domain\ValueObject\SupermarketId;

/**
 * The optional local AI that reads receipts first (PD-112, PD-113).
 */
interface ReceiptAi
{
    public function isConfigured(): bool;

    /**
     * @return ReadReceiptData|null what the AI read, or null on any failure
     */
    public function read(string $photo, SupermarketId $supermarketId): ?ReadReceiptData;
}
