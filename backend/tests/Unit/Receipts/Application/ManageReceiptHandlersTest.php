<?php

declare(strict_types=1);

namespace App\Tests\Unit\Receipts\Application;

use App\Receipts\Application\ConfirmReceipt\ConfirmReceiptCommand;
use App\Receipts\Application\ConfirmReceipt\ConfirmReceiptHandler;
use App\Receipts\Application\EditReceipt\DeleteReceiptCommand;
use App\Receipts\Application\EditReceipt\DeleteReceiptHandler;
use App\Receipts\Application\GetReceiptPhoto\GetReceiptPhotoHandler;
use App\Receipts\Application\GetReceiptPhoto\GetReceiptPhotoQuery;
use App\Receipts\Application\JoinReceipt\JoinReceiptCommand;
use App\Receipts\Application\JoinReceipt\JoinReceiptHandler;
use App\Receipts\Application\LinkLists\RemoveReceiptLinksOfListCommand;
use App\Receipts\Application\LinkLists\RemoveReceiptLinksOfListHandler;
use App\Receipts\Application\LinkLists\UnlinkOwnerReceiptsFromListCommand;
use App\Receipts\Application\LinkLists\UnlinkOwnerReceiptsFromListHandler;
use App\Receipts\Application\LinkLists\UnlinkReceiptFromListCommand;
use App\Receipts\Application\LinkLists\UnlinkReceiptFromListHandler;
use App\Receipts\Application\ManageReceipt\LeaveReceiptCommand;
use App\Receipts\Application\ManageReceipt\LeaveReceiptHandler;
use App\Receipts\Application\ManageReceipt\RegenerateReceiptShareTokenCommand;
use App\Receipts\Application\ManageReceipt\RegenerateReceiptShareTokenHandler;
use App\Receipts\Application\ManageReceipt\RemoveReceiptRecipientCommand;
use App\Receipts\Application\ManageReceipt\RemoveReceiptRecipientHandler;
use App\Receipts\Application\ReceiptListNotFound;
use App\Receipts\Domain\Model\NotAReceiptRecipient;
use App\Receipts\Domain\Model\OwnerCannotLeaveReceipt;
use App\Receipts\Domain\Model\ReceiptNotFound;
use App\Receipts\Domain\Model\ReceiptRecipientNotFound;
use App\Receipts\Domain\Model\ReceiptStillReading;
use App\Receipts\Domain\ValueObject\ListId;
use App\Receipts\Domain\ValueObject\ReceiptId;
use App\Receipts\Domain\ValueObject\ReceiptStatus;
use App\Shared\Domain\ValueObject\UserId;
use App\Tests\Support\Receipts\SequentialShareTokenGenerator;
use PHPUnit\Framework\Attributes\Test;

final class ManageReceiptHandlersTest extends ReceiptHandlersTestCase
{
    // Access (E23.6, PD-184)

    #[Test]
    public function the_owner_a_recipient_and_a_list_member_see_edit_and_confirm_the_receipt(): void
    {
        $receiptId = $this->draft();
        $this->join(self::PEDRO, $receiptId);

        foreach ([self::MARIA, self::PEDRO, self::JOAN] as $actor) {
            $this->updateReceipt($actor, $receiptId, '2026-11-14', 1000);
            $this->confirm($actor, $receiptId);
            self::assertSame(self::JPEG, $this->photo($actor, $receiptId));
        }
        self::assertSame(ReceiptStatus::CONFIRMED, $this->receipt($receiptId)->status());
    }

    #[Test]
    public function a_former_member_and_a_stranger_get_not_found_for_the_receipt_and_its_photo(): void
    {
        $receiptId = $this->draft();
        $this->lists->leave(self::LIST, self::JOAN);

        foreach ([self::JOAN, self::LAIA] as $actor) {
            self::expectExceptionIn(ReceiptNotFound::class, fn () => $this->updateReceipt($actor, $receiptId, '2026-11-14', 1000));
            self::expectExceptionIn(ReceiptNotFound::class, fn () => $this->photo($actor, $receiptId));
        }
    }

    #[Test]
    public function only_the_owner_deletes_links_regenerates_and_removes_recipients(): void
    {
        $receiptId = $this->draft();
        $this->join(self::PEDRO, $receiptId);

        foreach ([self::PEDRO, self::JOAN] as $actor) {
            self::expectExceptionIn(ReceiptNotFound::class, fn () => $this->delete($actor, $receiptId));
            self::expectExceptionIn(ReceiptNotFound::class, fn () => $this->linkToList($actor, $receiptId, self::OTHER_LIST_OF_JOAN));
            self::expectExceptionIn(ReceiptNotFound::class, fn () => $this->unlink($actor, $receiptId, self::LIST));
            self::expectExceptionIn(ReceiptNotFound::class, fn () => $this->regenerate($actor, $receiptId));
            self::expectExceptionIn(ReceiptNotFound::class, fn () => $this->removeRecipient($actor, $receiptId, self::PEDRO));
        }
        self::assertSame(1, $this->receipts->count());
    }

    // Sharing by link (E23.7, PD-182)

    #[Test]
    public function opening_the_link_saves_the_receipt_as_shared(): void
    {
        $receiptId = $this->draft(listId: null);

        self::assertSame($receiptId, $this->join(self::LAIA, $receiptId));
        self::assertSame($receiptId, $this->join(self::LAIA, $receiptId));
        self::assertSame($receiptId, $this->join(self::MARIA, $receiptId));

        self::assertCount(1, $this->receipt($receiptId)->recipients());
        self::assertTrue($this->receipt($receiptId)->isFollowedBy(UserId::fromString(self::LAIA)));
    }

    #[Test]
    public function an_unknown_malformed_or_regenerated_link_is_not_found(): void
    {
        $receiptId = $this->draft();
        $old = $this->receipt($receiptId)->shareToken()->value();
        $this->regenerate(self::MARIA, $receiptId);

        foreach ([$old, SequentialShareTokenGenerator::nth(99), 'short'] as $token) {
            self::expectExceptionIn(ReceiptNotFound::class, fn () => $this->joinWith(self::LAIA, $token));
        }
    }

    #[Test]
    public function regenerating_the_link_keeps_the_recipients(): void
    {
        $receiptId = $this->draft();
        $this->join(self::LAIA, $receiptId);

        $token = $this->regenerate(self::MARIA, $receiptId);

        self::assertSame($token, $this->receipt($receiptId)->shareToken()->value());
        self::assertSame($receiptId, $this->joinWith(self::PEDRO, $token));
        self::assertCount(2, $this->receipt($receiptId)->recipients());
    }

    #[Test]
    public function a_recipient_stops_following_and_follows_again_with_the_link(): void
    {
        $receiptId = $this->draft(listId: null);
        $this->join(self::LAIA, $receiptId);

        $this->leave(self::LAIA, $receiptId);
        self::expectExceptionIn(ReceiptNotFound::class, fn () => $this->photo(self::LAIA, $receiptId));

        $this->join(self::LAIA, $receiptId);
        self::assertSame(self::JPEG, $this->photo(self::LAIA, $receiptId));
    }

    #[Test]
    public function the_owner_and_a_list_only_member_cannot_stop_following(): void
    {
        $receiptId = $this->draft();

        self::expectExceptionIn(OwnerCannotLeaveReceipt::class, fn () => $this->leave(self::MARIA, $receiptId));
        self::expectExceptionIn(NotAReceiptRecipient::class, fn () => $this->leave(self::JOAN, $receiptId));
        self::expectExceptionIn(ReceiptNotFound::class, fn () => $this->leave(self::LAIA, $receiptId));
    }

    #[Test]
    public function the_owner_removes_a_recipient_who_can_follow_again(): void
    {
        $receiptId = $this->draft(listId: null);
        $this->join(self::LAIA, $receiptId);

        $this->removeRecipient(self::MARIA, $receiptId, self::LAIA);
        self::expectExceptionIn(ReceiptNotFound::class, fn () => $this->photo(self::LAIA, $receiptId));

        $this->join(self::LAIA, $receiptId);
        self::assertSame(self::JPEG, $this->photo(self::LAIA, $receiptId));
    }

    #[Test]
    public function removing_someone_who_does_not_follow_the_receipt_is_not_found(): void
    {
        $receiptId = $this->draft();

        self::expectExceptionIn(ReceiptRecipientNotFound::class, fn () => $this->removeRecipient(self::MARIA, $receiptId, self::JOAN));
        self::expectExceptionIn(ReceiptRecipientNotFound::class, fn () => $this->removeRecipient(self::MARIA, $receiptId, 'user-1'));
    }

    // Linking to lists (E23.8, PD-183)

    #[Test]
    public function the_members_of_a_linked_list_get_the_receipt_and_lose_it_when_unlinked(): void
    {
        $receiptId = $this->draft(listId: null);
        self::expectExceptionIn(ReceiptNotFound::class, fn () => $this->photo(self::JOAN, $receiptId));

        $this->linkToList(self::MARIA, $receiptId, self::LIST);
        self::assertSame(self::JPEG, $this->photo(self::JOAN, $receiptId));

        $this->unlink(self::MARIA, $receiptId, self::LIST);
        self::expectExceptionIn(ReceiptNotFound::class, fn () => $this->photo(self::JOAN, $receiptId));
    }

    #[Test]
    public function the_access_follows_the_list_membership(): void
    {
        $receiptId = $this->draft();
        $this->join(self::JOAN, $receiptId);

        $this->lists->join(self::LIST, self::LAIA);
        self::assertSame(self::JPEG, $this->photo(self::LAIA, $receiptId));

        $this->lists->leave(self::LIST, self::LAIA);
        $this->lists->leave(self::LIST, self::JOAN);
        self::expectExceptionIn(ReceiptNotFound::class, fn () => $this->photo(self::LAIA, $receiptId));
        self::assertSame(self::JPEG, $this->photo(self::JOAN, $receiptId));
    }

    #[Test]
    public function the_owner_links_only_lists_they_are_in(): void
    {
        $receiptId = $this->draft();

        self::expectExceptionIn(ReceiptListNotFound::class, fn () => $this->linkToList(self::MARIA, $receiptId, self::OTHER_LIST));
        self::expectExceptionIn(ReceiptListNotFound::class, fn () => $this->linkToList(self::MARIA, $receiptId, 'list-1'));
        self::assertEquals([ListId::fromString(self::LIST)], $this->receipt($receiptId)->linkedListIds());
    }

    #[Test]
    public function unlinking_a_list_that_is_not_linked_or_malformed_changes_nothing(): void
    {
        $receiptId = $this->draft();

        $this->unlink(self::MARIA, $receiptId, self::OTHER_LIST);
        $this->unlink(self::MARIA, $receiptId, 'list-1');

        self::assertEquals([ListId::fromString(self::LIST)], $this->receipt($receiptId)->linkedListIds());
    }

    // ShoppingList events (E23.9, PD-183)

    #[Test]
    public function deleting_a_list_unlinks_its_receipts_without_deleting_them(): void
    {
        $linked = $this->draft();
        $this->lists->join(self::OTHER_LIST, self::MARIA);
        $this->linkToList(self::MARIA, $linked, self::OTHER_LIST);
        $other = $this->draft(self::PEDRO, listId: self::OTHER_LIST);

        (new RemoveReceiptLinksOfListHandler($this->updater(), $this->receipts))(new RemoveReceiptLinksOfListCommand(self::LIST));
        (new RemoveReceiptLinksOfListHandler($this->updater(), $this->receipts))(new RemoveReceiptLinksOfListCommand('list-1'));

        self::assertEquals([ListId::fromString(self::OTHER_LIST)], $this->receipt($linked)->linkedListIds());
        self::assertEquals([ListId::fromString(self::OTHER_LIST)], $this->receipt($other)->linkedListIds());
        self::assertSame(2, $this->receipts->count());
        self::assertSame(2, $this->photos->count());
    }

    #[Test]
    public function a_member_who_leaves_a_list_has_their_receipts_unlinked_from_it_only(): void
    {
        $mine = $this->draft(self::JOAN);
        $this->linkToList(self::JOAN, $mine, self::OTHER_LIST_OF_JOAN);
        $marias = $this->draft(self::MARIA);

        $handler = new UnlinkOwnerReceiptsFromListHandler($this->updater(), $this->receipts);
        $handler(new UnlinkOwnerReceiptsFromListCommand(self::LIST, self::JOAN));
        $handler(new UnlinkOwnerReceiptsFromListCommand(self::LIST, 'user-1'));

        self::assertEquals([ListId::fromString(self::OTHER_LIST_OF_JOAN)], $this->receipt($mine)->linkedListIds());
        self::assertEquals([ListId::fromString(self::LIST)], $this->receipt($marias)->linkedListIds());
        self::assertSame(2, $this->photos->count());
    }

    // Duplicating (E23.10, PD-186)

    #[Test]
    public function anyone_with_access_duplicates_the_receipt_with_a_copy_of_its_photo(): void
    {
        $receiptId = $this->confirmed('2026-11-14', 1000);

        $copyId = $this->duplicate(self::JOAN, $receiptId);

        $copy = $this->receipt($copyId);
        self::assertSame(self::JOAN, $copy->ownerId()->value());
        self::assertSame($receiptId, $copy->duplicatedFrom()?->value());
        self::assertSame(ReceiptStatus::CONFIRMED, $copy->status());
        self::assertSame([], $copy->linkedListIds());
        self::assertSame(self::JPEG, $this->photos->read(ReceiptId::fromString($copyId)));
    }

    #[Test]
    public function a_receipt_still_being_read_is_not_duplicated_and_a_stranger_cannot_duplicate(): void
    {
        $reading = $this->upload();
        $draft = $this->draft();

        self::expectExceptionIn(ReceiptStillReading::class, fn () => $this->duplicate(self::MARIA, $reading));
        self::expectExceptionIn(ReceiptNotFound::class, fn () => $this->duplicate(self::LAIA, $draft));
        self::assertSame(2, $this->receipts->count());
        self::assertSame(2, $this->photos->count());
    }

    private function joinWith(string $actor, string $token): string
    {
        return (new JoinReceiptHandler($this->updater(), $this->receipts, $this->clock))(new JoinReceiptCommand($actor, $token));
    }

    private function leave(string $actor, string $receiptId): void
    {
        (new LeaveReceiptHandler($this->updater()))(new LeaveReceiptCommand($actor, $receiptId));
    }

    private function removeRecipient(string $actor, string $receiptId, string $userId): void
    {
        (new RemoveReceiptRecipientHandler($this->updater()))(new RemoveReceiptRecipientCommand($actor, $receiptId, $userId));
    }

    private function regenerate(string $actor, string $receiptId): string
    {
        return (new RegenerateReceiptShareTokenHandler($this->updater(), $this->tokens))(new RegenerateReceiptShareTokenCommand($actor, $receiptId));
    }

    private function unlink(string $actor, string $receiptId, string $listId): void
    {
        (new UnlinkReceiptFromListHandler($this->updater()))(new UnlinkReceiptFromListCommand($actor, $receiptId, $listId));
    }

    private function delete(string $actor, string $receiptId): void
    {
        (new DeleteReceiptHandler($this->updater(), $this->receipts, $this->photos))(new DeleteReceiptCommand($actor, $receiptId));
    }

    private function confirm(string $actor, string $receiptId): void
    {
        (new ConfirmReceiptHandler($this->updater(), $this->memory))(new ConfirmReceiptCommand($actor, $receiptId));
    }

    private function photo(string $actor, string $receiptId): string
    {
        return (new GetReceiptPhotoHandler($this->updater(), $this->photos))(new GetReceiptPhotoQuery($actor, $receiptId))->contents;
    }
}
