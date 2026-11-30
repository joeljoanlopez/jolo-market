<?php

declare(strict_types=1);

namespace App\Receipts\Application\ReadReceipt;

use App\Receipts\Domain\ValueObject\ReadBy;

/**
 * What a reader found on the photo. Anything it could not read is left out (PD-62).
 */
final readonly class ReadReceiptData
{
    /**
     * @param string|null        $date  "YYYY-MM-DD"
     * @param list<ReadLineData> $lines
     */
    public function __construct(
        public ReadBy $readBy,
        public ?string $date,
        public ?int $totalCents,
        public array $lines,
    ) {
    }

    /**
     * Whether it has a total and its products minus discounts equal it (PD-153).
     */
    public function addsUp(): bool
    {
        if (null === $this->totalCents) {
            return false;
        }
        $lines = 0;
        foreach ($this->lines as $line) {
            $lines += 'discount' === $line->kind ? -$line->amountCents : $line->amountCents;
        }

        return $lines === $this->totalCents;
    }
}
