<?php

declare(strict_types=1);

namespace App\ShoppingList\Application\ManageList;

/**
 * Application event published after a member left a list or was removed from it (PD-44), so other
 * contexts can drop what the member had shared through it, such as their recipes (PD-170).
 */
final readonly class ShoppingListMemberLeft
{
    public function __construct(
        public string $listId,
        public string $userId,
    ) {
    }
}
