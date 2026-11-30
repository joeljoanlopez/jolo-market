<?php

declare(strict_types=1);

namespace App\Tests\Support\Receipts;

use App\Receipts\Infrastructure\Reading\Ocr\ReceiptOcr;

/**
 * Gives the text the test says (null is a failure).
 */
final class FakeReceiptOcr implements ReceiptOcr
{
    public private(set) int $reads = 0;

    public function __construct(private readonly ?string $text)
    {
    }

    public function text(string $photo): ?string
    {
        ++$this->reads;

        return $this->text;
    }
}
