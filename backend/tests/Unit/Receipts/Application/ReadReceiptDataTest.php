<?php

declare(strict_types=1);

namespace App\Tests\Unit\Receipts\Application;

use App\Receipts\Application\ReadReceipt\ReadLineData;
use App\Receipts\Application\ReadReceipt\ReadReceiptData;
use App\Receipts\Domain\ValueObject\ReadBy;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ReadReceiptDataTest extends TestCase
{
    #[Test]
    public function it_adds_up_when_products_minus_discounts_equal_the_total(): void
    {
        self::assertTrue(self::reading(330, [self::product(290), self::product(100), self::discount(60)])->addsUp());
    }

    #[Test]
    public function it_does_not_add_up_when_the_lines_differ_from_the_total(): void
    {
        self::assertFalse(self::reading(4218, [self::product(4238)])->addsUp());
    }

    #[Test]
    public function it_does_not_add_up_without_a_total(): void
    {
        self::assertFalse(self::reading(null, [])->addsUp());
    }

    /**
     * @param list<ReadLineData> $lines
     */
    private static function reading(?int $totalCents, array $lines): ReadReceiptData
    {
        return new ReadReceiptData(ReadBy::AI, '2026-11-30', $totalCents, $lines);
    }

    private static function product(int $amountCents): ReadLineData
    {
        return new ReadLineData('product', 'LLET', 'units', 1, $amountCents);
    }

    private static function discount(int $amountCents): ReadLineData
    {
        return new ReadLineData('discount', '50% LLET', null, null, $amountCents);
    }
}
