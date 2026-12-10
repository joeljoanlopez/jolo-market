<?php

declare(strict_types=1);

namespace App\Tests\Support\Receipts;

use App\Receipts\Application\UserList;
use App\Receipts\Application\UserLists;
use App\Receipts\Domain\ValueObject\ListId;
use App\Shared\Domain\ValueObject\UserId;

/**
 * Lists with their users, standing for the ShoppingList context.
 */
final class InMemoryUserLists implements UserLists
{
    /** @var array<string, array{name: string, users: list<string>}> */
    private array $lists = [];

    public function add(string $listId, string $name, string ...$users): void
    {
        $this->lists[$listId] = ['name' => $name, 'users' => array_values($users)];
    }

    public function join(string $listId, string $userId): void
    {
        $this->lists[$listId]['users'][] = $userId;
    }

    public function leave(string $listId, string $userId): void
    {
        $this->lists[$listId]['users'] = array_values(array_diff($this->lists[$listId]['users'], [$userId]));
    }

    public function listsOf(UserId $userId): array
    {
        $found = [];
        foreach ($this->lists as $id => $list) {
            if (\in_array($userId->value(), $list['users'], true)) {
                $found[] = new UserList($id, $list['name']);
            }
        }

        return $found;
    }

    public function canAccess(UserId $userId, ListId $listId): bool
    {
        return \in_array($userId->value(), $this->lists[$listId->value()]['users'] ?? [], true);
    }
}
