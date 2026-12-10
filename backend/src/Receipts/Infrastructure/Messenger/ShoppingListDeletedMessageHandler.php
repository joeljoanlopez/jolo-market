<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure\Messenger;

use App\Receipts\Application\LinkLists\RemoveReceiptLinksOfListCommand;
use App\Receipts\Application\LinkLists\RemoveReceiptLinksOfListHandler;
use App\ShoppingList\Application\ManageList\ShoppingListDeleted;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * PD-183: run by the worker after a list is deleted, to unlink its receipts without deleting them.
 */
#[AsMessageHandler]
final readonly class ShoppingListDeletedMessageHandler
{
    public function __construct(private RemoveReceiptLinksOfListHandler $removeLinksOfList)
    {
    }

    public function __invoke(ShoppingListDeleted $event): void
    {
        ($this->removeLinksOfList)(new RemoveReceiptLinksOfListCommand($event->listId));
    }
}
