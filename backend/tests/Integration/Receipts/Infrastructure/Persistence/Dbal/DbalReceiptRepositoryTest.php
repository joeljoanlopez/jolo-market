<?php

declare(strict_types=1);

namespace App\Tests\Integration\Receipts\Infrastructure\Persistence\Dbal;

use App\Receipts\Domain\Model\LineKind;
use App\Receipts\Domain\Model\ReadResult;
use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\Model\ReceiptLine;
use App\Receipts\Domain\Model\Recipient;
use App\Receipts\Domain\Port\ReceiptChangedConcurrently;
use App\Receipts\Domain\ValueObject\LineQuantity;
use App\Receipts\Domain\ValueObject\LineText;
use App\Receipts\Domain\ValueObject\ListId;
use App\Receipts\Domain\ValueObject\PhotoType;
use App\Receipts\Domain\ValueObject\ProductId;
use App\Receipts\Domain\ValueObject\QuantityUnit;
use App\Receipts\Domain\ValueObject\ReadBy;
use App\Receipts\Domain\ValueObject\ReceiptDate;
use App\Receipts\Domain\ValueObject\ReceiptId;
use App\Receipts\Domain\ValueObject\ReceiptLineId;
use App\Receipts\Domain\ValueObject\ReceiptStatus;
use App\Receipts\Domain\ValueObject\ShareToken;
use App\Shared\Domain\ValueObject\Money;
use App\Shared\Domain\ValueObject\UserId;
use PHPUnit\Framework\Attributes\Test;

final class DbalReceiptRepositoryTest extends ReceiptsDbalTestCase
{
    #[Test]
    public function it_stores_and_loads_a_receipt_being_read(): void
    {
        $this->repository->save(self::uploaded(1));

        $receipt = $this->load(1);
        self::assertSame(self::MARIA, $receipt->ownerId()->value());
        self::assertSame(self::shareToken(1), $receipt->shareToken()->value());
        self::assertEquals([ListId::fromString(self::LIST)], $receipt->linkedListIds());
        self::assertSame([], $receipt->recipients());
        self::assertNull($receipt->duplicatedFrom());
        self::assertSame('mercadona', $receipt->supermarketId()->value());
        self::assertSame(PhotoType::PNG, $receipt->photoType());
        self::assertEquals(new \DateTimeImmutable('2026-11-14 18:00:00.123456', new \DateTimeZone('UTC')), $receipt->uploadedAt());
        self::assertSame(ReceiptStatus::READING, $receipt->status());
        self::assertNull($receipt->readBy());
        self::assertNull($receipt->date());
        self::assertNull($receipt->total());
        self::assertSame([], $receipt->lines());
        self::assertSame(2, $receipt->loadedVersion());
    }

    #[Test]
    public function it_stores_a_draft_with_its_lines_in_order_and_their_products(): void
    {
        $receipt = self::uploaded(1);
        $this->repository->save($receipt);
        $receipt = $this->load(1);
        $receipt->completeReading(ReadResult::read(ReadBy::OCR, ReceiptDate::fromString('2026-11-14'), Money::eur(1234), [
            ReceiptLine::product(self::lineId(2), LineText::fromString('PLÁTANO'), LineQuantity::kilograms(532), Money::eur(120)),
            ReceiptLine::product(self::lineId(1), LineText::fromString('LECHE'), LineQuantity::units(6), Money::eur(534)),
            ReceiptLine::discount(self::lineId(3), LineText::fromString('DTO'), Money::eur(50)),
        ]), new \DateTimeImmutable('2026-11-14 19:00:00'));
        $receipt->linkProduct(self::lineId(1), ProductId::fromString(self::MILK));
        $receipt->suggestProduct(self::lineId(2), ProductId::fromString(self::BREAD));
        $this->repository->save($receipt);

        $loaded = $this->load(1);
        self::assertSame(ReceiptStatus::DRAFT, $loaded->status());
        self::assertSame(ReadBy::OCR, $loaded->readBy());
        self::assertSame('2026-11-14', $loaded->date()?->value());
        self::assertSame(1234, $loaded->total()?->cents());
        self::assertSame($receipt->version(), $loaded->loadedVersion());
        [$banana, $milk, $discount] = $loaded->lines();
        self::assertSame(self::lineId(2)->value(), $banana->id()->value());
        self::assertSame('PLÁTANO', $banana->text()->value());
        self::assertSame(QuantityUnit::KG, $banana->quantity()?->unit());
        self::assertSame(532, $banana->quantity()->value());
        self::assertSame(120, $banana->amount()->cents());
        self::assertNull($banana->linkedProductId());
        self::assertSame(self::BREAD, $banana->suggestedProductId()?->value());
        self::assertSame(self::MILK, $milk->linkedProductId()?->value());
        self::assertSame(LineKind::DISCOUNT, $discount->kind());
        self::assertNull($discount->quantity());
    }

    #[Test]
    public function a_receipt_being_reread_keeps_its_draft_stored_and_remembers_a_failed_reread(): void
    {
        $this->repository->save(self::uploaded(1));
        $receipt = $this->load(1);
        $receipt->completeReading(ReadResult::read(ReadBy::OCR, ReceiptDate::fromString('2026-11-14'), Money::eur(534), [
            ReceiptLine::product(self::lineId(1), LineText::fromString('LECHE'), LineQuantity::units(6), Money::eur(534)),
        ]), new \DateTimeImmutable('2026-11-14 19:00:00'));
        $receipt->startRereading();
        $this->repository->save($receipt);

        $reading = $this->load(1);
        self::assertSame(ReceiptStatus::READING, $reading->status());
        self::assertSame(ReadBy::OCR, $reading->readBy());
        self::assertSame('2026-11-14', $reading->date()?->value());
        self::assertSame(534, $reading->total()?->cents());
        self::assertCount(1, $reading->lines());
        self::assertFalse($reading->lastRereadFailed());

        $reading->rereadFailed();
        $this->repository->save($reading);

        self::assertTrue($this->load(1)->lastRereadFailed());
    }

    #[Test]
    public function saving_rewrites_the_lines(): void
    {
        $this->repository->save(self::uploaded(1));
        $receipt = $this->load(1);
        $receipt->completeReading(ReadResult::failed(), new \DateTimeImmutable());
        $receipt->addDiscountLine(self::lineId(1), LineText::fromString('DTO'), Money::eur(1));
        $this->repository->save($receipt);

        $receipt = $this->load(1);
        $receipt->removeLine(self::lineId(1));
        $receipt->addDiscountLine(self::lineId(2), LineText::fromString('DTO 2'), Money::eur(2));
        $this->repository->save($receipt);

        $lines = $this->load(1)->lines();
        self::assertCount(1, $lines);
        self::assertSame('DTO 2', $lines[0]->text()->value());
    }

    #[Test]
    public function saving_a_receipt_someone_else_saved_or_deleted_meanwhile_fails(): void
    {
        $this->repository->save(self::uploaded(1));
        $first = $this->load(1);
        $second = $this->load(1);
        $first->completeReading(ReadResult::failed(), new \DateTimeImmutable());
        $second->completeReading(ReadResult::failed(), new \DateTimeImmutable());
        $this->repository->save($first);

        try {
            $this->repository->save($second);
            self::fail('Expected a ReceiptChangedConcurrently.');
        } catch (ReceiptChangedConcurrently) {
            $this->addToAssertionCount(1);
        }

        $this->repository->remove(ReceiptId::fromString(self::receiptId(1)));
        $this->expectException(ReceiptChangedConcurrently::class);
        $this->repository->save($first);
    }

    #[Test]
    public function it_stores_the_recipients_and_the_linked_lists_and_rewrites_them_on_save(): void
    {
        $this->repository->save(self::uploaded(1));
        $receipt = $this->load(1);
        $receipt->join(UserId::fromString(self::JOAN), new \DateTimeImmutable('2026-11-15 10:00:00.5', new \DateTimeZone('UTC')));
        $receipt->join(UserId::fromString(self::PEDRO), new \DateTimeImmutable('2026-11-15 11:00:00', new \DateTimeZone('UTC')));
        $receipt->linkToList(UserId::fromString(self::MARIA), ListId::fromString(self::OTHER_LIST));
        $receipt->regenerateShareToken(UserId::fromString(self::MARIA), ShareToken::fromString(self::shareToken(9)));
        $this->repository->save($receipt);

        $loaded = $this->load(1);
        self::assertEquals([
            new Recipient(UserId::fromString(self::JOAN), new \DateTimeImmutable('2026-11-15 10:00:00.5', new \DateTimeZone('UTC'))),
            new Recipient(UserId::fromString(self::PEDRO), new \DateTimeImmutable('2026-11-15 11:00:00', new \DateTimeZone('UTC'))),
        ], $loaded->recipients());
        self::assertEquals([ListId::fromString(self::LIST), ListId::fromString(self::OTHER_LIST)], $loaded->linkedListIds());
        self::assertSame(self::shareToken(9), $loaded->shareToken()->value());

        $loaded->leave(UserId::fromString(self::JOAN));
        $loaded->unlinkFromList(UserId::fromString(self::MARIA), ListId::fromString(self::LIST));
        $this->repository->save($loaded);

        $again = $this->load(1);
        self::assertCount(1, $again->recipients());
        self::assertEquals([ListId::fromString(self::OTHER_LIST)], $again->linkedListIds());
    }

    #[Test]
    public function it_finds_a_receipt_by_its_share_token_case_sensitively(): void
    {
        $this->repository->save(self::uploaded(1));

        self::assertSame(self::receiptId(1), $this->repository->findByShareToken(ShareToken::fromString(self::shareToken(1)))?->id()->value());
        self::assertNull($this->repository->findByShareToken(ShareToken::fromString(strtoupper(self::shareToken(1)))));
    }

    #[Test]
    public function it_finds_the_receipts_a_user_owns_follows_or_reaches_through_a_list_each_once(): void
    {
        $this->repository->save(self::uploaded(1, null, ownerId: self::JOAN));
        $followed = self::uploaded(2, null);
        $followed->join(UserId::fromString(self::JOAN), new \DateTimeImmutable());
        $this->repository->save($followed);
        $this->repository->save(self::uploaded(3, self::OTHER_LIST));
        $both = self::uploaded(4, self::OTHER_LIST);
        $both->join(UserId::fromString(self::JOAN), new \DateTimeImmutable());
        $this->repository->save($both);
        $this->repository->save(self::uploaded(5, self::LIST));

        $found = $this->repository->findAccessibleBy(UserId::fromString(self::JOAN), [ListId::fromString(self::OTHER_LIST)]);

        self::assertEqualsCanonicalizing([self::receiptId(1), self::receiptId(2), self::receiptId(3), self::receiptId(4)], self::idsOf($found));
        self::assertEqualsCanonicalizing([self::receiptId(1), self::receiptId(2), self::receiptId(4)], self::idsOf($this->repository->findAccessibleBy(UserId::fromString(self::JOAN), [])));
    }

    #[Test]
    public function it_finds_the_receipts_linked_to_a_list(): void
    {
        $this->repository->save(self::uploaded(1));
        $this->repository->save(self::uploaded(2));
        $this->repository->save(self::uploaded(3, self::OTHER_LIST));
        $this->repository->save(self::uploaded(4, null));

        self::assertEqualsCanonicalizing([self::receiptId(1), self::receiptId(2)], self::idsOf($this->repository->findLinkedToList(ListId::fromString(self::LIST))));
    }

    #[Test]
    public function a_copy_keeps_its_source_until_the_source_is_deleted(): void
    {
        $this->confirmed(1, '2026-11-14', 100);
        $copy = $this->load(1)->duplicate(
            ReceiptId::fromString(self::receiptId(2)),
            UserId::fromString(self::JOAN),
            ShareToken::fromString(self::shareToken(2)),
            [],
            new \DateTimeImmutable('2026-11-20 09:00:00', new \DateTimeZone('UTC')),
        );
        $this->repository->save($copy);

        self::assertSame(self::receiptId(1), $this->load(2)->duplicatedFrom()?->value());
        self::assertSame(ReceiptStatus::CONFIRMED, $this->load(2)->status());

        $this->repository->remove(ReceiptId::fromString(self::receiptId(1)));

        self::assertNull($this->load(2)->duplicatedFrom());
    }

    #[Test]
    public function removing_a_receipt_removes_its_lines(): void
    {
        $this->confirmed(1, '2026-11-14', 100);
        $receipt = $this->load(1);
        $receipt->addDiscountLine(self::lineId(1), LineText::fromString('DTO'), Money::eur(1));
        $this->repository->save($receipt);

        $this->repository->remove(ReceiptId::fromString(self::receiptId(1)));

        self::assertNull($this->repository->findById(ReceiptId::fromString(self::receiptId(1))));
        self::assertSame(0, $this->countRows('receipt_line'));
        self::assertSame(0, $this->countRows('receipt_list'));
    }

    #[Test]
    public function removing_a_receipt_removes_its_recipients(): void
    {
        $receipt = self::uploaded(1);
        $receipt->join(UserId::fromString(self::JOAN), new \DateTimeImmutable());
        $this->repository->save($receipt);

        $this->repository->remove(ReceiptId::fromString(self::receiptId(1)));

        self::assertSame(0, $this->countRows('receipt_recipient'));
    }

    /**
     * @param list<Receipt> $receipts
     *
     * @return list<string>
     */
    private static function idsOf(array $receipts): array
    {
        return array_map(static fn (Receipt $receipt): string => $receipt->id()->value(), $receipts);
    }

    private static function lineId(int $n): ReceiptLineId
    {
        return ReceiptLineId::fromString(\sprintf('0193cccc-0000-7000-8000-%012d', $n));
    }
}
