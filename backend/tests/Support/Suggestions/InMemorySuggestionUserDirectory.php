<?php

declare(strict_types=1);

namespace App\Tests\Support\Suggestions;

use App\Shared\Domain\ValueObject\UserId;
use App\Suggestions\Application\SuggestionUserDirectory;

final readonly class InMemorySuggestionUserDirectory implements SuggestionUserDirectory
{
    /**
     * @param array<string, string> $usernames by user id
     * @param list<string>          $admins    user ids
     */
    public function __construct(private array $usernames, private array $admins = [])
    {
    }

    public function usernamesOf(array $userIds): array
    {
        $found = [];
        foreach ($userIds as $id) {
            if (isset($this->usernames[$id->value()])) {
                $found[$id->value()] = $this->usernames[$id->value()];
            }
        }

        return $found;
    }

    public function isActiveAdmin(UserId $userId): bool
    {
        return \in_array($userId->value(), $this->admins, true);
    }
}
