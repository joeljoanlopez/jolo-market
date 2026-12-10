<?php

declare(strict_types=1);

namespace App\Tests\Unit\Receipts\Domain\Model;

use App\Receipts\Domain\Model\NotAReceiptRecipient;
use App\Receipts\Domain\Model\OwnerCannotLeaveReceipt;
use App\Receipts\Domain\Model\ReceiptNotFound;
use App\Receipts\Domain\Model\ReceiptRecipientNotFound;
use App\Receipts\Domain\Model\Recipient;
use App\Receipts\Domain\ValueObject\ListId;
use App\Receipts\Domain\ValueObject\ShareToken;
use App\Shared\Domain\ValueObject\UserId;
use PHPUnit\Framework\Attributes\Test;

final class ReceiptSharingTest extends ReceiptTestCase
{
    private const string JOAN = '0192f3a4-7b1c-7d2e-8f30-000000000002';
    private const string PEDRO = '0192f3a4-7b1c-7d2e-8f30-000000000003';
    private const string WEEKLY = '0193bbbb-0000-7000-8000-000000000001';
    private const string PARTY = '0193bbbb-0000-7000-8000-000000000002';

    #[Test]
    public function a_user_who_opens_the_link_becomes_a_recipient(): void
    {
        $receipt = self::uploaded();

        $receipt->join(self::user(self::JOAN), self::at('2026-11-15 10:00:00'));

        self::assertEquals([new Recipient(self::user(self::JOAN), self::at('2026-11-15 10:00:00'))], $receipt->recipients());
        self::assertTrue($receipt->isFollowedBy(self::user(self::JOAN)));
        self::assertSame(2, $receipt->version());
    }

    #[Test]
    public function joining_again_changes_nothing(): void
    {
        $receipt = self::uploaded();
        $receipt->join(self::user(self::JOAN), self::at('2026-11-15 10:00:00'));

        $receipt->join(self::user(self::JOAN), self::at('2026-11-15 11:00:00'));

        self::assertEquals([new Recipient(self::user(self::JOAN), self::at('2026-11-15 10:00:00'))], $receipt->recipients());
        self::assertSame(2, $receipt->version());
    }

    #[Test]
    public function the_owner_opening_their_own_link_changes_nothing(): void
    {
        $receipt = self::uploaded();

        $receipt->join(self::user(self::MARIA), self::at('2026-11-15 10:00:00'));

        self::assertSame([], $receipt->recipients());
        self::assertSame(1, $receipt->version());
    }

    #[Test]
    public function a_recipient_stops_following_the_receipt(): void
    {
        $receipt = self::uploaded();
        $receipt->join(self::user(self::JOAN), self::at('2026-11-15 10:00:00'));
        $receipt->join(self::user(self::PEDRO), self::at('2026-11-15 11:00:00'));

        $receipt->leave(self::user(self::JOAN));

        self::assertEquals([new Recipient(self::user(self::PEDRO), self::at('2026-11-15 11:00:00'))], $receipt->recipients());
        self::assertFalse($receipt->isFollowedBy(self::user(self::JOAN)));
    }

    #[Test]
    public function the_owner_cannot_stop_following_their_receipt(): void
    {
        $receipt = self::uploaded();

        $this->expectException(OwnerCannotLeaveReceipt::class);

        $receipt->leave(self::user(self::MARIA));
    }

    #[Test]
    public function someone_who_does_not_follow_the_receipt_cannot_stop_following_it(): void
    {
        $receipt = self::uploaded();

        $this->expectException(NotAReceiptRecipient::class);

        $receipt->leave(self::user(self::JOAN));
    }

    #[Test]
    public function the_owner_removes_a_recipient(): void
    {
        $receipt = self::uploaded();
        $receipt->join(self::user(self::JOAN), self::at('2026-11-15 10:00:00'));

        $receipt->removeRecipient(self::user(self::MARIA), self::user(self::JOAN));

        self::assertSame([], $receipt->recipients());
    }

    #[Test]
    public function a_removed_recipient_can_follow_the_receipt_again(): void
    {
        $receipt = self::uploaded();
        $receipt->join(self::user(self::JOAN), self::at('2026-11-15 10:00:00'));
        $receipt->removeRecipient(self::user(self::MARIA), self::user(self::JOAN));

        $receipt->join(self::user(self::JOAN), self::at('2026-11-15 12:00:00'));

        self::assertTrue($receipt->isFollowedBy(self::user(self::JOAN)));
    }

    #[Test]
    public function only_the_owner_removes_recipients(): void
    {
        $receipt = self::uploaded();
        $receipt->join(self::user(self::JOAN), self::at('2026-11-15 10:00:00'));
        $receipt->join(self::user(self::PEDRO), self::at('2026-11-15 11:00:00'));

        $this->expectException(ReceiptNotFound::class);

        $receipt->removeRecipient(self::user(self::JOAN), self::user(self::PEDRO));
    }

    #[Test]
    public function removing_someone_who_does_not_follow_the_receipt_is_not_found(): void
    {
        $receipt = self::uploaded();

        $this->expectException(ReceiptRecipientNotFound::class);

        $receipt->removeRecipient(self::user(self::MARIA), self::user(self::JOAN));
    }

    #[Test]
    public function regenerating_the_link_keeps_the_recipients(): void
    {
        $receipt = self::uploaded();
        $receipt->join(self::user(self::JOAN), self::at('2026-11-15 10:00:00'));

        $receipt->regenerateShareToken(self::user(self::MARIA), ShareToken::fromString('maria-receipt-token-0000000002'));

        self::assertSame('maria-receipt-token-0000000002', $receipt->shareToken()->value());
        self::assertTrue($receipt->isFollowedBy(self::user(self::JOAN)));
    }

    #[Test]
    public function only_the_owner_regenerates_the_link(): void
    {
        $receipt = self::uploaded();
        $receipt->join(self::user(self::JOAN), self::at('2026-11-15 10:00:00'));

        $this->expectException(ReceiptNotFound::class);

        $receipt->regenerateShareToken(self::user(self::JOAN), ShareToken::fromString('maria-receipt-token-0000000002'));
    }

    #[Test]
    public function only_the_owner_deletes_the_receipt(): void
    {
        $receipt = self::uploaded();
        $receipt->delete(self::user(self::MARIA));

        $this->expectException(ReceiptNotFound::class);

        $receipt->delete(self::user(self::JOAN));
    }

    #[Test]
    public function the_owner_links_the_receipt_to_lists(): void
    {
        $receipt = self::uploaded();

        $receipt->linkToList(self::user(self::MARIA), self::list(self::WEEKLY));
        $receipt->linkToList(self::user(self::MARIA), self::list(self::PARTY));

        self::assertEquals([self::list(self::WEEKLY), self::list(self::PARTY)], $receipt->linkedListIds());
        self::assertTrue($receipt->isLinkedTo(self::list(self::PARTY)));
    }

    #[Test]
    public function linking_a_linked_list_again_changes_nothing(): void
    {
        $receipt = self::uploaded();
        $receipt->linkToList(self::user(self::MARIA), self::list(self::WEEKLY));

        $receipt->linkToList(self::user(self::MARIA), self::list(self::WEEKLY));

        self::assertEquals([self::list(self::WEEKLY)], $receipt->linkedListIds());
        self::assertSame(2, $receipt->version());
    }

    #[Test]
    public function only_the_owner_links_the_receipt(): void
    {
        $receipt = self::uploaded();

        $this->expectException(ReceiptNotFound::class);

        $receipt->linkToList(self::user(self::JOAN), self::list(self::WEEKLY));
    }

    #[Test]
    public function the_owner_unlinks_the_receipt_from_a_list(): void
    {
        $receipt = self::uploaded();
        $receipt->linkToList(self::user(self::MARIA), self::list(self::WEEKLY));
        $receipt->linkToList(self::user(self::MARIA), self::list(self::PARTY));

        $receipt->unlinkFromList(self::user(self::MARIA), self::list(self::WEEKLY));

        self::assertEquals([self::list(self::PARTY)], $receipt->linkedListIds());
        self::assertFalse($receipt->isLinkedTo(self::list(self::WEEKLY)));
    }

    #[Test]
    public function unlinking_a_list_that_is_not_linked_changes_nothing(): void
    {
        $receipt = self::uploaded();

        $receipt->unlinkFromList(self::user(self::MARIA), self::list(self::WEEKLY));

        self::assertSame(1, $receipt->version());
    }

    #[Test]
    public function only_the_owner_unlinks_the_receipt(): void
    {
        $receipt = self::uploaded();
        $receipt->linkToList(self::user(self::MARIA), self::list(self::WEEKLY));

        $this->expectException(ReceiptNotFound::class);

        $receipt->unlinkFromList(self::user(self::JOAN), self::list(self::WEEKLY));
    }

    #[Test]
    public function a_list_that_is_gone_is_forgotten_without_an_actor(): void
    {
        $receipt = self::uploaded();
        $receipt->linkToList(self::user(self::MARIA), self::list(self::WEEKLY));

        $receipt->forgetList(self::list(self::WEEKLY));

        self::assertSame([], $receipt->linkedListIds());
    }

    private static function user(string $id): UserId
    {
        return UserId::fromString($id);
    }

    private static function list(string $id): ListId
    {
        return ListId::fromString($id);
    }
}
