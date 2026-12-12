<?php

declare(strict_types=1);

namespace App\Receipts\Application\Availability;

final readonly class ReceiptsAvailability
{
    public function __construct(public bool $receiptAiEnabled)
    {
    }
}
