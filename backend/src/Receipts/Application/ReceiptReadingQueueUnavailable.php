<?php

declare(strict_types=1);

namespace App\Receipts\Application;

use App\Shared\Domain\Exception\Unavailable;

/**
 * The reading could not be queued for the worker (PD-236). A re-read answers 502.
 */
final class ReceiptReadingQueueUnavailable extends Unavailable
{
    public static function because(string $reason): self
    {
        return new self('The receipt reading could not be queued: '.$reason.'.');
    }
}
