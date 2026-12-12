<?php

declare(strict_types=1);

namespace App\Tests\Unit\Receipts\Application;

use App\Receipts\Application\Availability\GetReceiptsAvailabilityHandler;
use App\Tests\Support\Receipts\FixedReceiptAiAvailability;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class GetReceiptsAvailabilityHandlerTest extends TestCase
{
    #[Test]
    public function rereading_is_enabled_only_with_the_receipt_ai(): void
    {
        self::assertTrue((new GetReceiptsAvailabilityHandler(new FixedReceiptAiAvailability(true)))()->receiptAiEnabled);
        self::assertFalse((new GetReceiptsAvailabilityHandler(new FixedReceiptAiAvailability(false)))()->receiptAiEnabled);
    }
}
