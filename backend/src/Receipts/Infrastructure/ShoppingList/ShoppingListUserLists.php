<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure\ShoppingList;

use App\Receipts\Application\UserList;
use App\Receipts\Application\UserLists;
use App\Receipts\Domain\ValueObject\ListId;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\ValueObject\UserId;
use App\ShoppingList\Application\CheckListAccess\CheckListAccessHandler;
use App\ShoppingList\Application\CheckListAccess\CheckListAccessQuery;
use App\ShoppingList\Application\GetMyLists\GetMyListsHandler;
use App\ShoppingList\Application\GetMyLists\GetMyListsQuery;
use App\ShoppingList\Application\GetMyLists\MyListSummary;

/**
 * Asks ShoppingList's application query APIs (E23.15), never its domain (Deptrac). Its not found is
 * the shopping list's domain exception, so it is caught by its parent, the shared NotFound.
 */
final readonly class ShoppingListUserLists implements UserLists
{
    public function __construct(
        private GetMyListsHandler $getMyLists,
        private CheckListAccessHandler $checkListAccess,
    ) {
    }

    public function listsOf(UserId $userId): array
    {
        return array_map(
            static fn (MyListSummary $list): UserList => new UserList($list->id, $list->name),
            ($this->getMyLists)(new GetMyListsQuery($userId->value())),
        );
    }

    public function canAccess(UserId $userId, ListId $listId): bool
    {
        try {
            ($this->checkListAccess)(new CheckListAccessQuery($userId->value(), $listId->value()));

            return true;
        } catch (NotFound) {
            return false;
        }
    }
}
