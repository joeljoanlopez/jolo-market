<?php

declare(strict_types=1);

namespace App\Recipes\Application;

use App\Recipes\Domain\ValueObject\ListId;
use App\Shared\Domain\ValueObject\UserId;

/**
 * Port to the ShoppingList context (E18.7): the lists a user owns or has joined. A recipe linked
 * to one of them is open to that user (PD-139).
 */
interface UserLists
{
    /**
     * @return list<UserList> the lists the user owns or has joined
     */
    public function listsOf(UserId $userId): array;

    public function canAccess(UserId $userId, ListId $listId): bool;
}
