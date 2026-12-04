<?php

declare(strict_types=1);

namespace App\Recipes\Application;

use App\Shared\Domain\ValueObject\UserId;

/**
 * Port to the Identity context (E18.6): recipes show their owner and recipients by username.
 */
interface RecipeUserDirectory
{
    /**
     * @param list<UserId> $userIds
     *
     * @return array<string, string> username by user id; unknown ids are left out
     */
    public function usernamesOf(array $userIds): array;
}
