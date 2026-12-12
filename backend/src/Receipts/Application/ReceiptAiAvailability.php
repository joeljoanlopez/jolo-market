<?php

declare(strict_types=1);

namespace App\Receipts\Application;

/**
 * Whether the receipt AI is configured (RECEIPT_AI_BASE_URL, PD-113). Without it a re-read would read the photo
 * with the same OCR the same way, so there is no re-read (PD-236).
 */
interface ReceiptAiAvailability
{
    public function isConfigured(): bool;
}
