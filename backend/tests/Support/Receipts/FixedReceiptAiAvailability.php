<?php

declare(strict_types=1);

namespace App\Tests\Support\Receipts;

use App\Receipts\Application\ReceiptAiAvailability;

final readonly class FixedReceiptAiAvailability implements ReceiptAiAvailability
{
    public function __construct(private bool $configured)
    {
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }
}
