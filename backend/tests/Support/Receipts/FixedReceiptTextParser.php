<?php

declare(strict_types=1);

namespace App\Tests\Support\Receipts;

use App\Receipts\Application\ReadReceipt\ReadReceiptData;
use App\Receipts\Infrastructure\Reading\Parser\ReceiptTextParser;

final readonly class FixedReceiptTextParser implements ReceiptTextParser
{
    public function __construct(private ReadReceiptData $reading)
    {
    }

    public function parse(string $text): ReadReceiptData
    {
        return $this->reading;
    }
}
