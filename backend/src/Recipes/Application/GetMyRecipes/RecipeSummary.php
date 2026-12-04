<?php

declare(strict_types=1);

namespace App\Recipes\Application\GetMyRecipes;

use App\Recipes\Application\UserList;

/**
 * $lists are the viewer's lists the recipe is linked to: for the owner, every linked list; for
 * anyone else, the lists through which it arrives (PD-139).
 */
final readonly class RecipeSummary
{
    /**
     * @param list<UserList> $lists
     */
    public function __construct(
        public string $id,
        public string $name,
        public int $ingredientCount,
        public string $ownerUsername,
        public array $lists,
    ) {
    }
}
