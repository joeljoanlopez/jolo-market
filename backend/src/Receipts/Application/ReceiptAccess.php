<?php

declare(strict_types=1);

namespace App\Receipts\Application;

use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\Model\ReceiptNotFound;
use App\Receipts\Domain\ValueObject\ListId;
use App\Shared\Domain\ValueObject\UserId;

/**
 * Who may see, edit and confirm a receipt: its owner, its recipients and the users of the lists it
 * is linked to (PD-182 to PD-184). List membership is asked to ShoppingList every time, so the
 * access follows it: joining the list gives it, leaving takes it away.
 */
final readonly class ReceiptAccess
{
    public function __construct(private UserLists $lists)
    {
    }

    public function roleOf(Receipt $receipt, UserId $actor): ?ReceiptRole
    {
        if ($receipt->isOwnedBy($actor)) {
            return ReceiptRole::Owner;
        }
        if ($receipt->isFollowedBy($actor)) {
            return ReceiptRole::Recipient;
        }

        return [] === $this->listsThrough($receipt, $actor) ? null : ReceiptRole::ListMember;
    }

    /**
     * @throws ReceiptNotFound when the actor may not see the receipt (PD-15)
     */
    public function assertCanSee(Receipt $receipt, UserId $actor): ReceiptRole
    {
        return $this->roleOf($receipt, $actor) ?? throw ReceiptNotFound::withId($receipt->id()->value());
    }

    /**
     * @return list<UserList> the actor's lists the receipt is linked to
     */
    public function listsThrough(Receipt $receipt, UserId $actor): array
    {
        if ([] === $receipt->linkedListIds()) {
            return [];
        }

        return self::linkedAmong($receipt, $this->lists->listsOf($actor));
    }

    /**
     * @param list<UserList> $lists
     *
     * @return list<UserList> those of $lists the receipt is linked to
     */
    public static function linkedAmong(Receipt $receipt, array $lists): array
    {
        return array_values(array_filter(
            $lists,
            static fn (UserList $list): bool => $receipt->isLinkedTo(ListId::fromString($list->id)),
        ));
    }
}
