<?php

declare(strict_types=1);

namespace App\Tests\Unit\Receipts\Domain\Model;

use App\Receipts\Domain\Model\ReadResult;
use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\Model\ReceiptAlreadyRead;
use App\Receipts\Domain\Model\ReceiptNotRereadable;
use App\Receipts\Domain\Model\ReceiptStillReading;
use App\Receipts\Domain\ValueObject\LineQuantity;
use App\Receipts\Domain\ValueObject\LineText;
use App\Receipts\Domain\ValueObject\ListId;
use App\Receipts\Domain\ValueObject\ProductId;
use App\Receipts\Domain\ValueObject\ReadBy;
use App\Receipts\Domain\ValueObject\ReceiptDate;
use App\Receipts\Domain\ValueObject\ReceiptStatus;
use App\Shared\Domain\ValueObject\Money;
use App\Shared\Domain\ValueObject\UserId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class ReceiptRereadingTest extends ReceiptTestCase
{
    private const string NOW = '2026-11-14 19:00:00';

    #[Test]
    public function a_draft_starts_rereading_and_keeps_what_it_had(): void
    {
        $receipt = self::readDraft();

        $receipt->startRereading();

        self::assertSame(ReceiptStatus::READING, $receipt->status());
        self::assertSame(ReadBy::OCR, $receipt->readBy());
        self::assertSame('2026-11-13', $receipt->date()?->value());
        self::assertSame(1000, $receipt->total()?->cents());
        self::assertCount(1, $receipt->lines());
        self::assertTrue($receipt->hasUnsavedChanges());
    }

    #[Test]
    public function a_confirmed_receipt_is_not_reread(): void
    {
        $receipt = self::readDraft();
        $receipt->confirm();

        $this->expectException(ReceiptNotRereadable::class);

        $receipt->startRereading();
    }

    #[Test]
    public function a_receipt_being_read_is_not_reread(): void
    {
        $this->expectException(ReceiptStillReading::class);

        self::uploaded()->startRereading();
    }

    #[Test]
    public function a_reread_that_reads_replaces_the_draft(): void
    {
        $receipt = self::readDraft();
        $receipt->startRereading();

        $receipt->completeReading(ReadResult::read(ReadBy::AI, ReceiptDate::fromString('2026-11-16'), Money::eur(250), [self::productLine(5, 'PAN', 250)]), self::at(self::NOW));

        self::assertSame(ReceiptStatus::DRAFT, $receipt->status());
        self::assertSame(ReadBy::AI, $receipt->readBy());
        self::assertNull($receipt->date(), 'A date in the future is still left out.');
        self::assertSame(250, $receipt->total()?->cents());
        self::assertSame(['PAN'], array_map(static fn ($line): string => $line->text()->value(), $receipt->lines()));
        self::assertFalse($receipt->lastRereadFailed());
    }

    #[Test]
    public function a_failed_reread_keeps_the_previous_draft_and_remembers_it(): void
    {
        $receipt = self::readDraft();
        $receipt->linkProduct(self::lineId(1), ProductId::fromString(self::MILK));
        $receipt->startRereading();

        $receipt->rereadFailed();

        self::assertSame(ReceiptStatus::DRAFT, $receipt->status());
        self::assertSame(ReadBy::OCR, $receipt->readBy());
        self::assertSame('2026-11-13', $receipt->date()?->value());
        self::assertSame(1000, $receipt->total()?->cents());
        self::assertSame(self::MILK, $receipt->lines()[0]->linkedProductId()?->value());
        self::assertTrue($receipt->lastRereadFailed());
    }

    #[Test]
    public function only_a_receipt_being_read_can_fail_a_reread(): void
    {
        $this->expectException(ReceiptAlreadyRead::class);

        self::readDraft()->rereadFailed();
    }

    #[Test]
    public function a_reread_that_was_not_queued_is_the_draft_it_was(): void
    {
        $receipt = self::failedReread();
        $receipt->startRereading();

        $receipt->rereadNotQueued(true);

        self::assertSame(ReceiptStatus::DRAFT, $receipt->status());
        self::assertSame(ReadBy::OCR, $receipt->readBy());
        self::assertCount(1, $receipt->lines());
        self::assertTrue($receipt->lastRereadFailed());
    }

    #[Test]
    public function a_new_draft_has_no_failed_reread(): void
    {
        self::assertFalse(self::readDraft()->lastRereadFailed());
    }

    /**
     * @return iterable<string, array{\Closure(Receipt): void}>
     */
    public static function edits(): iterable
    {
        yield 'changing the date' => [static fn (Receipt $r) => $r->changeDate(ReceiptDate::fromString('2026-11-12'), self::at(self::NOW))];
        yield 'changing the total' => [static fn (Receipt $r) => $r->changeTotal(Money::eur(900))];
        yield 'adding a line' => [static fn (Receipt $r) => $r->addProductLine(self::lineId(9), LineText::fromString('PAN'), LineQuantity::units(1), Money::eur(100))];
        yield 'adding a discount' => [static fn (Receipt $r) => $r->addDiscountLine(self::lineId(9), LineText::fromString('DTO'), Money::eur(100))];
        yield 'editing a line' => [static fn (Receipt $r) => $r->updateLine(self::lineId(1), LineText::fromString('LECHE'), LineQuantity::units(1), Money::eur(1000))];
        yield 'removing a line' => [static fn (Receipt $r) => $r->removeLine(self::lineId(1))];
        yield 'linking a product' => [static fn (Receipt $r) => $r->linkProduct(self::lineId(1), ProductId::fromString(self::MILK))];
        yield 'unlinking a product' => [static fn (Receipt $r) => $r->unlink(self::lineId(1))];
        yield 'confirming' => [static fn (Receipt $r) => $r->confirm()];
        yield 'starting another re-read' => [static fn (Receipt $r) => $r->startRereading()];
    }

    /**
     * @param \Closure(Receipt): void $edit
     */
    #[Test]
    #[DataProvider('edits')]
    public function an_edit_clears_the_failed_reread(\Closure $edit): void
    {
        $receipt = self::failedReread();

        $edit($receipt);

        self::assertFalse($receipt->lastRereadFailed());
    }

    #[Test]
    public function sharing_and_linking_lists_keep_the_failed_reread(): void
    {
        $receipt = self::failedReread();

        $receipt->join(UserId::fromString('0192f3a4-7b1c-7d2e-8f30-000000000002'), self::at(self::NOW));
        $receipt->linkToList($receipt->ownerId(), ListId::fromString('0192aaaa-0000-7000-8000-000000000001'));
        $receipt->forgetList(ListId::fromString('0192aaaa-0000-7000-8000-000000000001'));

        self::assertTrue($receipt->lastRereadFailed());
    }

    private static function readDraft(): Receipt
    {
        $receipt = self::uploaded();
        $receipt->completeReading(ReadResult::read(ReadBy::OCR, ReceiptDate::fromString('2026-11-13'), Money::eur(1000), [self::productLine(1, 'LECHE ENTERA', 1000)]), self::at(self::NOW));

        return $receipt;
    }

    private static function failedReread(): Receipt
    {
        $receipt = self::readDraft();
        $receipt->startRereading();
        $receipt->rereadFailed();

        return $receipt;
    }
}
