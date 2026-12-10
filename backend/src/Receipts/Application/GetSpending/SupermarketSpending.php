<?php

declare(strict_types=1);

namespace App\Receipts\Application\GetSpending;

final readonly class SupermarketSpending
{
    public function __construct(
        public string $supermarketId,
        public string $supermarketName,
        public int $totalCents,
    ) {
    }
}
