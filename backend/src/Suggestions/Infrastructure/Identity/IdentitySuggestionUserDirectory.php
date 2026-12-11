<?php

declare(strict_types=1);

namespace App\Suggestions\Infrastructure\Identity;

use App\Identity\Application\AdminActor;
use App\Identity\Application\AdminRequired;
use App\Identity\Application\UserDirectory\FindUsernamesHandler;
use App\Identity\Application\UserDirectory\FindUsernamesQuery;
use App\Shared\Domain\ValueObject\UserId;
use App\Suggestions\Application\SuggestionUserDirectory;

/**
 * Reads usernames and the admin check through Identity's application layer, never its domain (Deptrac).
 */
final readonly class IdentitySuggestionUserDirectory implements SuggestionUserDirectory
{
    public function __construct(private FindUsernamesHandler $findUsernames, private AdminActor $adminActor)
    {
    }

    public function usernamesOf(array $userIds): array
    {
        if ([] === $userIds) {
            return [];
        }

        return ($this->findUsernames)(new FindUsernamesQuery(array_map(static fn (UserId $id): string => $id->value(), $userIds)));
    }

    public function isActiveAdmin(UserId $userId): bool
    {
        try {
            $this->adminActor->require($userId->value());

            return true;
        } catch (AdminRequired) {
            return false;
        }
    }
}
