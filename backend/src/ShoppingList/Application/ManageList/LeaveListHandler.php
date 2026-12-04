<?php

declare(strict_types=1);

namespace App\ShoppingList\Application\ManageList;

use App\Shared\Domain\Clock;
use App\Shared\Domain\ValueObject\UserId;
use App\ShoppingList\Application\ListUpdater;
use App\ShoppingList\Application\ShoppingListEvents;
use App\ShoppingList\Domain\Model\ShoppingList;

/**
 * PD-44: a member leaves on their own and can join again later through a valid link. Other
 * contexts are told afterwards (PD-170).
 */
final readonly class LeaveListHandler
{
    public function __construct(
        private ListUpdater $updater,
        private Clock $clock,
        private ShoppingListEvents $events,
    ) {
    }

    public function __invoke(LeaveListCommand $command): void
    {
        $actor = UserId::fromString($command->actorId);

        $listId = $this->updater->update($command->listId, function (ShoppingList $list) use ($actor): string {
            $list->leave($actor, $this->clock->now());

            return $list->id()->value();
        });
        $this->events->memberLeft(new ShoppingListMemberLeft($listId, $actor->value()));
    }
}
