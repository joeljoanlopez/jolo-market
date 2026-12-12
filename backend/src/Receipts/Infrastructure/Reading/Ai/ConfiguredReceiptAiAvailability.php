<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure\Reading\Ai;

use App\Receipts\Application\ReceiptAiAvailability;

/**
 * The receipt AI is configured when RECEIPT_AI_BASE_URL is set (PD-113, PD-236), as the reader itself decides.
 */
final readonly class ConfiguredReceiptAiAvailability implements ReceiptAiAvailability
{
    public function __construct(private ReceiptAi $ai)
    {
    }

    public function isConfigured(): bool
    {
        return $this->ai->isConfigured();
    }
}
