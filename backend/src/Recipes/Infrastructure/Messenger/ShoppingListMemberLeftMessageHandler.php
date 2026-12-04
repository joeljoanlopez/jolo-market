<?php

declare(strict_types=1);

namespace App\Recipes\Infrastructure\Messenger;

use App\Recipes\Application\LinkLists\UnlinkOwnerRecipesFromListCommand;
use App\Recipes\Application\LinkLists\UnlinkOwnerRecipesFromListHandler;
use App\ShoppingList\Application\ManageList\ShoppingListMemberLeft;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * PD-170: run by the worker after a member left a list or was removed, to unlink the recipes they
 * own from it.
 */
#[AsMessageHandler]
final readonly class ShoppingListMemberLeftMessageHandler
{
    public function __construct(private UnlinkOwnerRecipesFromListHandler $unlinkOwnerRecipes)
    {
    }

    public function __invoke(ShoppingListMemberLeft $event): void
    {
        ($this->unlinkOwnerRecipes)(new UnlinkOwnerRecipesFromListCommand($event->listId, $event->userId));
    }
}
