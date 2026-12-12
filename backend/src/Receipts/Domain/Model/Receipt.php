<?php

declare(strict_types=1);

namespace App\Receipts\Domain\Model;

use App\Receipts\Domain\ValueObject\InvalidReceiptDate;
use App\Receipts\Domain\ValueObject\LineQuantity;
use App\Receipts\Domain\ValueObject\LineText;
use App\Receipts\Domain\ValueObject\ListId;
use App\Receipts\Domain\ValueObject\PhotoType;
use App\Receipts\Domain\ValueObject\ProductId;
use App\Receipts\Domain\ValueObject\ReadBy;
use App\Receipts\Domain\ValueObject\ReceiptDate;
use App\Receipts\Domain\ValueObject\ReceiptId;
use App\Receipts\Domain\ValueObject\ReceiptLineId;
use App\Receipts\Domain\ValueObject\ReceiptStatus;
use App\Receipts\Domain\ValueObject\ShareToken;
use App\Receipts\Domain\ValueObject\SupermarketId;
use App\Shared\Domain\ValueObject\Money;
use App\Shared\Domain\ValueObject\UserId;

/**
 * The photo of a supermarket receipt, owned by whoever uploaded it (PD-182), read by the worker
 * into a draft, reviewed and confirmed (PD-65). Only confirmed receipts count as spending (PD-185).
 *
 * The owner, the recipients who followed its secret link and the members of the lists it is
 * linked to see, edit and confirm it (PD-183, PD-184). List membership lives in ShoppingList, so
 * the application decides who may edit; the owner-only actions (delete, link lists, regenerate the
 * link, remove recipients) are checked here, and anyone else is told it does not exist (PD-15).
 *
 * Every change moves the version; the version it was loaded with stays apart, so saving can
 * check nobody saved or deleted it in between.
 */
final class Receipt
{
    public const int MAX_LINES = 200;

    /**
     * @param list<Recipient>   $recipients
     * @param list<ListId>      $linkedListIds
     * @param list<ReceiptLine> $lines
     */
    private function __construct(
        private readonly ReceiptId $id,
        private readonly UserId $ownerId,
        private readonly SupermarketId $supermarketId,
        private readonly PhotoType $photoType,
        private readonly \DateTimeImmutable $uploadedAt,
        private ShareToken $shareToken,
        private array $recipients,
        private array $linkedListIds,
        private readonly ?ReceiptId $duplicatedFrom,
        private ReceiptStatus $status,
        private ?ReadBy $readBy,
        private ?ReceiptDate $date,
        private ?Money $total,
        private array $lines,
        private int $version,
        private readonly int $loadedVersion,
        private bool $lastRereadFailed = false,
    ) {
    }

    /**
     * PD-182: the uploader owns it; it starts not shared and not linked to any list.
     */
    public static function upload(ReceiptId $id, UserId $ownerId, SupermarketId $supermarketId, PhotoType $photoType, ShareToken $shareToken, \DateTimeImmutable $uploadedAt): self
    {
        return new self($id, $ownerId, $supermarketId, $photoType, $uploadedAt, $shareToken, [], [], null, ReceiptStatus::READING, null, null, null, [], 1, 0);
    }

    /**
     * Rebuilds a stored receipt. Only persistence adapters call it.
     *
     * @param list<Recipient>   $recipients    in the order they joined
     * @param list<ListId>      $linkedListIds in the order they were linked
     * @param list<ReceiptLine> $lines         in their order on the receipt
     */
    public static function reconstitute(
        ReceiptId $id,
        UserId $ownerId,
        SupermarketId $supermarketId,
        PhotoType $photoType,
        \DateTimeImmutable $uploadedAt,
        ShareToken $shareToken,
        array $recipients,
        array $linkedListIds,
        ?ReceiptId $duplicatedFrom,
        ReceiptStatus $status,
        ?ReadBy $readBy,
        ?ReceiptDate $date,
        ?Money $total,
        array $lines,
        int $version,
        bool $lastRereadFailed = false,
    ): self {
        return new self($id, $ownerId, $supermarketId, $photoType, $uploadedAt, $shareToken, $recipients, $linkedListIds, $duplicatedFrom, $status, $readBy, $date, $total, $lines, $version, $version, $lastRereadFailed);
    }

    public function __clone()
    {
        $this->lines = array_map(static fn (ReceiptLine $line): ReceiptLine => clone $line, $this->lines);
    }

    public function isOwnedBy(UserId $userId): bool
    {
        return $this->ownerId->equals($userId);
    }

    public function isFollowedBy(UserId $userId): bool
    {
        return null !== $this->recipientIndexOf($userId);
    }

    public function isLinkedTo(ListId $listId): bool
    {
        return null !== $this->linkIndexOf($listId);
    }

    /**
     * Idempotent; the owner opening their own link is a no-op. A removed recipient may follow it
     * again while the link is valid (PD-182).
     */
    public function join(UserId $userId, \DateTimeImmutable $now): void
    {
        if ($this->isOwnedBy($userId) || $this->isFollowedBy($userId)) {
            return;
        }

        $this->recipients[] = new Recipient($userId, $now);
        $this->changed();
    }

    /**
     * PD-182, PD-183: a recipient stops following on their own; the owner can only delete it, and
     * a member who reaches it only through a list cannot.
     */
    public function leave(UserId $actor): void
    {
        if ($this->isOwnedBy($actor)) {
            throw OwnerCannotLeaveReceipt::create();
        }

        $index = $this->recipientIndexOf($actor) ?? throw NotAReceiptRecipient::withId($actor->value());
        $this->dropRecipientAt($index);
    }

    public function removeRecipient(UserId $actor, UserId $recipient): void
    {
        $this->assertOwner($actor);
        $index = $this->recipientIndexOf($recipient) ?? throw ReceiptRecipientNotFound::withId($recipient->value());
        $this->dropRecipientAt($index);
    }

    /**
     * The old link stops working; current recipients stay (PD-184).
     */
    public function regenerateShareToken(UserId $actor, ShareToken $shareToken): void
    {
        $this->assertOwner($actor);

        $this->shareToken = $shareToken;
        $this->changed();
    }

    /**
     * PD-184: only the owner deletes the receipt. The repository then removes it for everyone.
     */
    public function delete(UserId $actor): void
    {
        $this->assertOwner($actor);
    }

    /**
     * PD-183: only the owner links the receipt; linking twice is a no-op. Whether the owner may use
     * the list is the application's to check, as the list lives in another context.
     */
    public function linkToList(UserId $actor, ListId $listId): void
    {
        $this->assertOwner($actor);
        if ($this->isLinkedTo($listId)) {
            return;
        }

        $this->linkedListIds[] = $listId;
        $this->changed();
    }

    public function unlinkFromList(UserId $actor, ListId $listId): void
    {
        $this->assertOwner($actor);

        $this->forgetList($listId);
    }

    /**
     * Drops the link to a list that was deleted, or that the owner is no longer in (PD-183).
     * Nobody asks for it, so there is no actor.
     */
    public function forgetList(ListId $listId): void
    {
        $index = $this->linkIndexOf($listId);
        if (null === $index) {
            return;
        }

        $links = $this->linkedListIds;
        unset($links[$index]);
        $this->linkedListIds = array_values($links);
        $this->changed();
    }

    /**
     * PD-186: a new receipt of $owner with the same supermarket, photo type, reading, date, total,
     * lines (with their links and suggestions) and status, not shared and not linked. It remembers
     * where it came from, so the personal spending does not count the purchase twice.
     *
     * @param list<ReceiptLineId> $lineIds one new id per line, in order
     */
    public function duplicate(ReceiptId $id, UserId $owner, ShareToken $shareToken, array $lineIds, \DateTimeImmutable $now): self
    {
        $this->assertRead();

        $lines = [];
        foreach ($this->lines as $index => $line) {
            $lines[] = $line->copy($lineIds[$index]);
        }

        return new self($id, $owner, $this->supermarketId, $this->photoType, $now, $shareToken, [], [], $this->id, $this->status, $this->readBy, $this->date, $this->total, $lines, 1, 0);
    }

    /**
     * PD-65: the draft holds what was read; a date in the future cannot be right, so it is left out.
     */
    public function completeReading(ReadResult $result, \DateTimeImmutable $now): void
    {
        if (ReceiptStatus::READING !== $this->status) {
            throw ReceiptAlreadyRead::withId($this->id->value());
        }

        $this->status = ReceiptStatus::DRAFT;
        $this->readBy = $result->readBy;
        $this->date = null !== $result->date && $result->date->isAfter(ReceiptDate::today($now)) ? null : $result->date;
        $this->total = $result->total;
        $this->lines = $result->lines;
        $this->changed();
    }

    /**
     * PD-234, PD-237: a draft is read again from its photo. It is reading until the worker ends, and keeps
     * what it had, so a re-read that reads nothing can go back to it. A confirmed receipt is never re-read.
     */
    public function startRereading(): void
    {
        $this->assertRead();
        if (ReceiptStatus::CONFIRMED === $this->status) {
            throw ReceiptNotRereadable::confirmed($this->id->value());
        }

        $this->status = ReceiptStatus::READING;
        $this->edited();
    }

    /**
     * PD-237, PD-238: the AI and the OCR read nothing again, so the previous draft stays, untouched, and the
     * receipt remembers it until its next edit, re-read or confirmation.
     */
    public function rereadFailed(): void
    {
        if (ReceiptStatus::READING !== $this->status) {
            throw ReceiptAlreadyRead::withId($this->id->value());
        }

        $this->status = ReceiptStatus::DRAFT;
        $this->lastRereadFailed = true;
        $this->changed();
    }

    /**
     * The worker could not be asked to read it again, so it is the draft it was (PD-236), with the notice of a
     * failed re-read as it had it.
     */
    public function rereadNotQueued(bool $lastRereadFailed): void
    {
        if (ReceiptStatus::READING !== $this->status) {
            throw ReceiptAlreadyRead::withId($this->id->value());
        }

        $this->status = ReceiptStatus::DRAFT;
        $this->lastRereadFailed = $lastRereadFailed;
        $this->changed();
    }

    /**
     * Whether the last re-read read nothing and the previous draft was kept (PD-238).
     */
    public function lastRereadFailed(): bool
    {
        return $this->lastRereadFailed;
    }

    public function addProductLine(ReceiptLineId $lineId, LineText $text, LineQuantity $quantity, Money $amount): void
    {
        $this->addLine(ReceiptLine::product($lineId, $text, $quantity, $amount));
    }

    public function addDiscountLine(ReceiptLineId $lineId, LineText $text, Money $amount): void
    {
        $this->addLine(ReceiptLine::discount($lineId, $text, $amount));
    }

    /**
     * The quantity is required for a product line and must be null for a discount line.
     */
    public function updateLine(ReceiptLineId $lineId, LineText $text, ?LineQuantity $quantity, Money $amount): void
    {
        $this->assertRead();
        $this->line($lineId)->edit($text, $quantity, $amount);
        $this->edited();
    }

    public function removeLine(ReceiptLineId $lineId): void
    {
        $this->assertRead();
        $lines = $this->lines;
        unset($lines[$this->indexOf($lineId)]);
        $this->lines = array_values($lines);
        $this->edited();
    }

    /**
     * The product must be of the receipt's supermarket; the application checks it (PD-67).
     */
    public function linkProduct(ReceiptLineId $lineId, ProductId $productId): void
    {
        $this->assertRead();
        $this->line($lineId)->link($productId);
        $this->edited();
    }

    /**
     * A suggested product is shown but not linked until a member accepts it (PD-67).
     */
    public function suggestProduct(ReceiptLineId $lineId, ProductId $productId): void
    {
        $this->assertRead();
        $this->line($lineId)->suggest($productId);
        $this->changed();
    }

    public function unlink(ReceiptLineId $lineId): void
    {
        $this->assertRead();
        $this->line($lineId)->unlink();
        $this->edited();
    }

    /**
     * PD-66: the date is never in the future, as a day in Europe/Madrid.
     */
    public function changeDate(ReceiptDate $date, \DateTimeImmutable $now): void
    {
        $this->assertRead();
        if ($date->isAfter(ReceiptDate::today($now))) {
            throw InvalidReceiptDate::inTheFuture($date->value());
        }

        $this->date = $date;
        $this->edited();
    }

    public function changeTotal(Money $total): void
    {
        $this->assertRead();
        if (0 === $total->cents()) {
            throw InvalidReceiptAmount::notPositive();
        }

        $this->total = $total;
        $this->edited();
    }

    /**
     * A draft becomes confirmed; confirming a confirmed receipt again is allowed (PD-130).
     * Differences between lines and total do not stop it (PD-66).
     */
    public function confirm(): void
    {
        $this->assertRead();
        if (null === $this->date || null === $this->total) {
            throw ReceiptNotConfirmable::missingDateOrTotal();
        }

        $this->status = ReceiptStatus::CONFIRMED;
        $this->edited();
    }

    public function isConfirmed(): bool
    {
        return ReceiptStatus::CONFIRMED === $this->status;
    }

    /**
     * Null while there is no total to compare with (PD-66).
     */
    public function difference(): ?ReceiptDifference
    {
        if (null === $this->total) {
            return null;
        }

        $products = Money::eur(0);
        $discounts = Money::eur(0);
        foreach ($this->lines as $line) {
            if ($line->isProduct()) {
                $products = $products->add($line->amount());
            } else {
                $discounts = $discounts->add($line->amount());
            }
        }

        return ReceiptDifference::between($products, $discounts, $this->total);
    }

    public function id(): ReceiptId
    {
        return $this->id;
    }

    public function ownerId(): UserId
    {
        return $this->ownerId;
    }

    public function shareToken(): ShareToken
    {
        return $this->shareToken;
    }

    /**
     * @return list<Recipient> in the order they joined
     */
    public function recipients(): array
    {
        return $this->recipients;
    }

    /**
     * @return list<ListId> in the order they were linked
     */
    public function linkedListIds(): array
    {
        return $this->linkedListIds;
    }

    /**
     * The receipt this one is a copy of (PD-186); null for an uploaded receipt.
     */
    public function duplicatedFrom(): ?ReceiptId
    {
        return $this->duplicatedFrom;
    }

    public function supermarketId(): SupermarketId
    {
        return $this->supermarketId;
    }

    public function photoType(): PhotoType
    {
        return $this->photoType;
    }

    public function uploadedAt(): \DateTimeImmutable
    {
        return $this->uploadedAt;
    }

    public function status(): ReceiptStatus
    {
        return $this->status;
    }

    /**
     * Null while it is being read (PD-114).
     */
    public function readBy(): ?ReadBy
    {
        return $this->readBy;
    }

    public function date(): ?ReceiptDate
    {
        return $this->date;
    }

    public function total(): ?Money
    {
        return $this->total;
    }

    /**
     * @return list<ReceiptLine> in their order on the receipt
     */
    public function lines(): array
    {
        return $this->lines;
    }

    public function version(): int
    {
        return $this->version;
    }

    /**
     * The version it was loaded with; 0 for a receipt that was never saved.
     */
    public function loadedVersion(): int
    {
        return $this->loadedVersion;
    }

    public function hasUnsavedChanges(): bool
    {
        return $this->version !== $this->loadedVersion;
    }

    private function addLine(ReceiptLine $line): void
    {
        $this->assertRead();
        if (\count($this->lines) >= self::MAX_LINES) {
            throw TooManyReceiptLines::max(self::MAX_LINES);
        }

        $this->lines[] = $line;
        $this->edited();
    }

    private function assertRead(): void
    {
        if (ReceiptStatus::READING === $this->status) {
            throw ReceiptStillReading::withId($this->id->value());
        }
    }

    private function assertOwner(UserId $actor): void
    {
        if (!$this->isOwnedBy($actor)) {
            throw ReceiptNotFound::withId($this->id->value());
        }
    }

    private function dropRecipientAt(int $index): void
    {
        $recipients = $this->recipients;
        unset($recipients[$index]);
        $this->recipients = array_values($recipients);
        $this->changed();
    }

    private function recipientIndexOf(UserId $userId): ?int
    {
        foreach ($this->recipients as $index => $recipient) {
            if ($recipient->userId->equals($userId)) {
                return $index;
            }
        }

        return null;
    }

    private function linkIndexOf(ListId $listId): ?int
    {
        foreach ($this->linkedListIds as $index => $linked) {
            if ($linked->equals($listId)) {
                return $index;
            }
        }

        return null;
    }

    private function line(ReceiptLineId $lineId): ReceiptLine
    {
        return $this->lines[$this->indexOf($lineId)];
    }

    private function indexOf(ReceiptLineId $lineId): int
    {
        foreach ($this->lines as $index => $line) {
            if ($line->id()->equals($lineId)) {
                return $index;
            }
        }

        throw ReceiptLineNotFound::withId($lineId->value());
    }

    private function changed(): void
    {
        ++$this->version;
    }

    /**
     * A change of the content: the notice of a failed re-read goes away (PD-238).
     */
    private function edited(): void
    {
        $this->lastRereadFailed = false;
        $this->changed();
    }
}
