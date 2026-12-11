<?php

declare(strict_types=1);

namespace App\Suggestions\Application;

use App\Shared\Domain\ValueObject\UserId;

/**
 * Port to the Identity context: the authors' usernames (PD-212) and who is an admin (PD-15).
 */
interface SuggestionUserDirectory
{
    /**
     * @param list<UserId> $userIds
     *
     * @return array<string, string> username by user id; unknown ids are left out
     */
    public function usernamesOf(array $userIds): array;

    public function isActiveAdmin(UserId $userId): bool;
}
