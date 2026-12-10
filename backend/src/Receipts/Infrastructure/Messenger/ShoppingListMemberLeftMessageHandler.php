<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure\Messenger;

use App\Receipts\Application\LinkLists\UnlinkOwnerReceiptsFromListCommand;
use App\Receipts\Application\LinkLists\UnlinkOwnerReceiptsFromListHandler;
use App\ShoppingList\Application\ManageList\ShoppingListMemberLeft;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * PD-183: run by the worker after a member left a list or was removed, to unlink the receipts they
 * own from it.
 */
#[AsMessageHandler]
final readonly class ShoppingListMemberLeftMessageHandler
{
    public function __construct(private UnlinkOwnerReceiptsFromListHandler $unlinkOwnerReceipts)
    {
    }

    public function __invoke(ShoppingListMemberLeft $event): void
    {
        ($this->unlinkOwnerReceipts)(new UnlinkOwnerReceiptsFromListCommand($event->listId, $event->userId));
    }
}
