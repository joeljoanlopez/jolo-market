<?php

declare(strict_types=1);

namespace App\Tests\Support\ShoppingList;

use App\ShoppingList\Application\ManageList\ShoppingListDeleted;
use App\ShoppingList\Application\ManageList\ShoppingListMemberLeft;
use App\ShoppingList\Application\ShoppingListEvents;

final class RecordingShoppingListEvents implements ShoppingListEvents
{
    /** @var list<ShoppingListDeleted|ShoppingListMemberLeft> */
    private array $published = [];

    /** @var (callable(): void)|null */
    private $onPublish;

    /**
     * @param callable(): void $check runs when an event is published, to see the state at that moment
     */
    public function onPublish(callable $check): void
    {
        $this->onPublish = $check;
    }

    public function listDeleted(ShoppingListDeleted $event): void
    {
        $this->publish($event);
    }

    public function memberLeft(ShoppingListMemberLeft $event): void
    {
        $this->publish($event);
    }

    /**
     * @return list<ShoppingListDeleted|ShoppingListMemberLeft>
     */
    public function published(): array
    {
        return $this->published;
    }

    private function publish(ShoppingListDeleted|ShoppingListMemberLeft $event): void
    {
        if (null !== $this->onPublish) {
            ($this->onPublish)();
        }
        $this->published[] = $event;
    }
}
