<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure\Reading\Ocr;

/**
 * Turns a receipt photo into its printed text, for the chain parsers (PD-62).
 */
interface ReceiptOcr
{
    /**
     * @return string|null the text, or null when the photo could not be read
     */
    public function text(string $photo): ?string;
}
