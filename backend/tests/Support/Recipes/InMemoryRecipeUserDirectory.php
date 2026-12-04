<?php

declare(strict_types=1);

namespace App\Tests\Support\Recipes;

use App\Recipes\Application\RecipeUserDirectory;

final readonly class InMemoryRecipeUserDirectory implements RecipeUserDirectory
{
    /**
     * @param array<string, string> $usernames by user id
     */
    public function __construct(private array $usernames)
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
}
