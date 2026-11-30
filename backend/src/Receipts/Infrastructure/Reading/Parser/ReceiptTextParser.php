<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure\Reading\Parser;

use App\Receipts\Application\ReadReceipt\ReadReceiptData;

/**
 * Turns the OCR text of one chain's receipt into a reading (PD-62). Anything it cannot read is
 * left out rather than guessed.
 */
interface ReceiptTextParser
{
    public function parse(string $text): ReadReceiptData;
}
