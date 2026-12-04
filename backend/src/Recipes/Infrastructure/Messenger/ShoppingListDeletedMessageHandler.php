<?php

declare(strict_types=1);

namespace App\Recipes\Infrastructure\Messenger;

use App\Recipes\Application\LinkLists\RemoveLinksOfListCommand;
use App\Recipes\Application\LinkLists\RemoveLinksOfListHandler;
use App\ShoppingList\Application\ManageList\ShoppingListDeleted;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * PD-139: run by the worker after a list is deleted, to unlink its recipes without deleting them.
 */
#[AsMessageHandler]
final readonly class ShoppingListDeletedMessageHandler
{
    public function __construct(private RemoveLinksOfListHandler $removeLinksOfList)
    {
    }

    public function __invoke(ShoppingListDeleted $event): void
    {
        ($this->removeLinksOfList)(new RemoveLinksOfListCommand($event->listId));
    }
}
