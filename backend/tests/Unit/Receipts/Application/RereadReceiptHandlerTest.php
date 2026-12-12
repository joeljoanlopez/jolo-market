<?php

declare(strict_types=1);

namespace App\Tests\Unit\Receipts\Application;

use App\Receipts\Application\ReceiptReadingQueueUnavailable;
use App\Receipts\Application\RereadReceipt\RereadReceiptCommand;
use App\Receipts\Application\RereadReceipt\RereadReceiptHandler;
use App\Receipts\Domain\Model\ReceiptNotFound;
use App\Receipts\Domain\Model\ReceiptNotRereadable;
use App\Receipts\Domain\Model\ReceiptStillReading;
use App\Receipts\Domain\ValueObject\ReadBy;
use App\Receipts\Domain\ValueObject\ReceiptStatus;
use App\Tests\Support\Receipts\FixedReceiptAiAvailability;
use PHPUnit\Framework\Attributes\Test;

final class RereadReceiptHandlerTest extends ReceiptHandlersTestCase
{
    private FixedReceiptAiAvailability $ai;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ai = new FixedReceiptAiAvailability(true);
    }

    #[Test]
    public function the_owner_starts_reading_a_draft_again_and_the_worker_is_asked_to_read_it(): void
    {
        $receiptId = $this->draft();
        $this->updateReceipt(self::MARIA, $receiptId, '2026-11-13', 1000);

        $this->reread(self::MARIA, $receiptId);

        $receipt = $this->receipt($receiptId);
        self::assertSame(ReceiptStatus::READING, $receipt->status());
        self::assertSame(ReadBy::NONE, $receipt->readBy());
        self::assertSame('2026-11-13', $receipt->date()?->value());
        self::assertSame([$receiptId, $receiptId], $this->queue->requested());
    }

    #[Test]
    public function a_recipient_and_a_list_member_reread_it_too(): void
    {
        $byRecipient = $this->draft();
        $this->join(self::PEDRO, $byRecipient);
        $byMember = $this->draft();

        $this->reread(self::PEDRO, $byRecipient);
        $this->reread(self::JOAN, $byMember);

        self::assertSame(ReceiptStatus::READING, $this->receipt($byRecipient)->status());
        self::assertSame(ReceiptStatus::READING, $this->receipt($byMember)->status());
    }

    #[Test]
    public function a_stranger_and_an_unknown_or_malformed_receipt_get_not_found(): void
    {
        $receiptId = $this->draft();

        self::expectExceptionIn(ReceiptNotFound::class, fn () => $this->reread(self::LAIA, $receiptId));
        self::expectExceptionIn(ReceiptNotFound::class, fn () => $this->reread(self::MARIA, self::UNKNOWN));
        self::expectExceptionIn(ReceiptNotFound::class, fn () => $this->reread(self::MARIA, 'not-a-uuid'));
        self::assertSame(ReceiptStatus::DRAFT, $this->receipt($receiptId)->status());
    }

    #[Test]
    public function without_the_receipt_ai_it_is_not_found(): void
    {
        $receiptId = $this->draft();
        $this->ai = new FixedReceiptAiAvailability(false);

        self::expectExceptionIn(ReceiptNotFound::class, fn () => $this->reread(self::MARIA, $receiptId));
        self::assertSame(ReceiptStatus::DRAFT, $this->receipt($receiptId)->status());
        self::assertCount(1, $this->queue->requested());
    }

    #[Test]
    public function a_confirmed_receipt_or_one_being_read_is_a_conflict(): void
    {
        $confirmed = $this->confirmed('2026-11-14', 1000);
        $reading = $this->upload();

        self::expectExceptionIn(ReceiptNotRereadable::class, fn () => $this->reread(self::MARIA, $confirmed));
        self::expectExceptionIn(ReceiptStillReading::class, fn () => $this->reread(self::MARIA, $reading));
        self::assertSame(ReceiptStatus::CONFIRMED, $this->receipt($confirmed)->status());
    }

    #[Test]
    public function when_it_cannot_be_queued_the_receipt_stays_as_it_was(): void
    {
        $receiptId = $this->draft();
        $this->queue->failNext();

        self::expectExceptionIn(ReceiptReadingQueueUnavailable::class, fn () => $this->reread(self::MARIA, $receiptId));

        $receipt = $this->receipt($receiptId);
        self::assertSame(ReceiptStatus::DRAFT, $receipt->status());
        self::assertSame(ReadBy::NONE, $receipt->readBy());
        self::assertFalse($receipt->lastRereadFailed());
    }

    #[Test]
    public function when_it_cannot_be_queued_a_failed_reread_is_still_told(): void
    {
        $receiptId = $this->draft();
        $this->reread(self::MARIA, $receiptId);
        $this->readByWorker($receiptId);
        self::assertTrue($this->receipt($receiptId)->lastRereadFailed());
        $this->queue->failNext();

        self::expectExceptionIn(ReceiptReadingQueueUnavailable::class, fn () => $this->reread(self::MARIA, $receiptId));

        self::assertTrue($this->receipt($receiptId)->lastRereadFailed());
        self::assertSame(ReceiptStatus::DRAFT, $this->receipt($receiptId)->status());
    }

    private function reread(string $actor, string $receiptId): void
    {
        (new RereadReceiptHandler($this->updater(), $this->ai, $this->queue))(new RereadReceiptCommand($actor, $receiptId));
    }
}
