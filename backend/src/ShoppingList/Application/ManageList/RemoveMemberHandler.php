<?php

declare(strict_types=1);

namespace App\ShoppingList\Application\ManageList;

use App\Shared\Domain\Clock;
use App\Shared\Domain\ValueObject\InvalidUuid;
use App\Shared\Domain\ValueObject\UserId;
use App\ShoppingList\Application\ListUpdater;
use App\ShoppingList\Application\ShoppingListEvents;
use App\ShoppingList\Domain\Model\MemberNotFound;
use App\ShoppingList\Domain\Model\ShoppingList;
use App\ShoppingList\Domain\Model\ShoppingListNotFound;

/**
 * PD-44: the owner removes a member, who may join again through a valid link. Other contexts are
 * told afterwards, as when a member leaves (PD-170).
 */
final readonly class RemoveMemberHandler
{
    public function __construct(
        private ListUpdater $updater,
        private Clock $clock,
        private ShoppingListEvents $events,
    ) {
    }

    public function __invoke(RemoveMemberCommand $command): void
    {
        $actor = UserId::fromString($command->actorId);

        [$listId, $member] = $this->updater->update($command->listId, function (ShoppingList $list) use ($actor, $command): array {
            try {
                $member = UserId::fromString($command->userId);
            } catch (InvalidUuid) {
                // Only the owner may learn who is not a member; anyone else gets the list's 404.
                throw $list->isOwnedBy($actor) ? MemberNotFound::withId($command->userId) : ShoppingListNotFound::withId($list->id()->value());
            }
            $list->removeMember($actor, $member, $this->clock->now());

            return [$list->id()->value(), $member->value()];
        });
        $this->events->memberLeft(new ShoppingListMemberLeft($listId, $member));
    }
}
