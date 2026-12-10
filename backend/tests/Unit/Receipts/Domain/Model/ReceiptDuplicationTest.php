<?php

declare(strict_types=1);

namespace App\Tests\Unit\Receipts\Domain\Model;

use App\Receipts\Domain\Model\ReadResult;
use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\Model\ReceiptStillReading;
use App\Receipts\Domain\ValueObject\ListId;
use App\Receipts\Domain\ValueObject\PhotoType;
use App\Receipts\Domain\ValueObject\ProductId;
use App\Receipts\Domain\ValueObject\ReadBy;
use App\Receipts\Domain\ValueObject\ReceiptDate;
use App\Receipts\Domain\ValueObject\ReceiptId;
use App\Receipts\Domain\ValueObject\ReceiptStatus;
use App\Receipts\Domain\ValueObject\ShareToken;
use App\Shared\Domain\ValueObject\Money;
use App\Shared\Domain\ValueObject\UserId;
use PHPUnit\Framework\Attributes\Test;

final class ReceiptDuplicationTest extends ReceiptTestCase
{
    private const string COPY = '0193aaaa-0000-7000-8000-000000000002';
    private const string JOAN = '0192f3a4-7b1c-7d2e-8f30-000000000002';
    private const string WEEKLY = '0193bbbb-0000-7000-8000-000000000001';

    #[Test]
    public function the_copy_belongs_to_whoever_duplicates_it_and_remembers_its_source(): void
    {
        $copy = $this->duplicate(self::confirmedReceipt());

        self::assertSame(self::COPY, $copy->id()->value());
        self::assertSame(self::JOAN, $copy->ownerId()->value());
        self::assertSame('joan-receipt-token-000000000001', $copy->shareToken()->value());
        self::assertSame(self::RECEIPT, $copy->duplicatedFrom()?->value());
        self::assertEquals(self::at('2026-11-20 09:00:00'), $copy->uploadedAt());
        self::assertSame(0, $copy->loadedVersion());
    }

    #[Test]
    public function the_copy_is_not_shared_and_not_linked(): void
    {
        $copy = $this->duplicate(self::confirmedReceipt());

        self::assertSame([], $copy->recipients());
        self::assertSame([], $copy->linkedListIds());
    }

    #[Test]
    public function the_copy_has_the_same_supermarket_photo_type_date_total_reading_and_status(): void
    {
        $copy = $this->duplicate(self::confirmedReceipt());

        self::assertSame('mercadona', $copy->supermarketId()->value());
        self::assertSame(PhotoType::JPEG, $copy->photoType());
        self::assertSame('2026-11-14', $copy->date()?->value());
        self::assertSame(310, $copy->total()?->cents());
        self::assertSame(ReadBy::AI, $copy->readBy());
        self::assertSame(ReceiptStatus::CONFIRMED, $copy->status());
    }

    #[Test]
    public function a_duplicated_draft_stays_a_draft(): void
    {
        $receipt = self::uploaded();
        $receipt->completeReading(ReadResult::failed(), self::at('2026-11-14 18:01:00'));

        self::assertSame(ReceiptStatus::DRAFT, $this->duplicate($receipt)->status());
    }

    #[Test]
    public function the_copy_has_the_same_lines_with_new_ids_links_and_suggestions(): void
    {
        $copy = $this->duplicate(self::confirmedReceipt());

        $lines = $copy->lines();
        self::assertCount(3, $lines);
        self::assertTrue($lines[0]->id()->equals(self::lineId(11)));
        self::assertSame('LECHE ENTERA', $lines[0]->text()->value());
        self::assertSame(200, $lines[0]->amount()->cents());
        self::assertSame(self::MILK, $lines[0]->linkedProductId()?->value());
        self::assertTrue($lines[1]->id()->equals(self::lineId(12)));
        self::assertSame(self::BREAD, $lines[1]->suggestedProductId()?->value());
        self::assertNull($lines[1]->linkedProductId());
        self::assertTrue($lines[2]->id()->equals(self::lineId(13)));
        self::assertFalse($lines[2]->isProduct());
    }

    #[Test]
    public function editing_the_copy_leaves_the_original_as_it_was(): void
    {
        $receipt = self::confirmedReceipt();
        $copy = $this->duplicate($receipt);

        $copy->unlink(self::lineId(11));

        self::assertSame(self::MILK, $receipt->lines()[0]->linkedProductId()?->value());
    }

    #[Test]
    public function a_receipt_still_being_read_cannot_be_duplicated(): void
    {
        $this->expectException(ReceiptStillReading::class);

        $this->duplicate(self::uploaded());
    }

    private function duplicate(Receipt $receipt): Receipt
    {
        return $receipt->duplicate(
            ReceiptId::fromString(self::COPY),
            UserId::fromString(self::JOAN),
            ShareToken::fromString('joan-receipt-token-000000000001'),
            [self::lineId(11), self::lineId(12), self::lineId(13)],
            self::at('2026-11-20 09:00:00'),
        );
    }

    private static function confirmedReceipt(): Receipt
    {
        $receipt = self::uploaded();
        $receipt->completeReading(
            ReadResult::read(ReadBy::AI, ReceiptDate::fromString('2026-11-14'), Money::eur(310), [
                self::productLine(1, 'LECHE ENTERA', 200),
                self::productLine(2, 'PAN MOLDE', 150),
                self::discountLine(3, 'DESCUENTO', 40),
            ]),
            self::at('2026-11-14 18:01:00'),
        );
        $receipt->linkProduct(self::lineId(1), ProductId::fromString(self::MILK));
        $receipt->suggestProduct(self::lineId(2), ProductId::fromString(self::BREAD));
        $receipt->linkToList(UserId::fromString(self::MARIA), ListId::fromString(self::WEEKLY));
        $receipt->join(UserId::fromString(self::JOAN), self::at('2026-11-15 10:00:00'));
        $receipt->confirm();

        return $receipt;
    }
}
