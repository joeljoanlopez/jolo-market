<?php

declare(strict_types=1);

namespace App\Tests\Support\Receipts;

use App\Receipts\Infrastructure\Reading\Ai\ReceiptPhotoPreparer;

final readonly class FixedPhotoPreparer implements ReceiptPhotoPreparer
{
    public function __construct(private ?string $prepared)
    {
    }

    public function forAi(string $photo): ?string
    {
        return $this->prepared;
    }
}
