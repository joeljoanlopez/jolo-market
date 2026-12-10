<?php

declare(strict_types=1);

namespace App\Receipts\Application\GetMyReceipts;

/**
 * The receipts page (PD-190): own and shared receipts together, grouped by status.
 */
final readonly class MyReceiptsView
{
    /**
     * @param list<ReceiptSummary> $pending   reading and draft, newest upload first
     * @param list<ReceiptSummary> $confirmed newest receipt date first
     */
    public function __construct(
        public array $pending,
        public array $confirmed,
    ) {
    }
}
