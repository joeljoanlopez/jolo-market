<?php

declare(strict_types=1);

namespace App\ShoppingList\Application\EditItems;

/**
 * How many ingredients were added, and how many were skipped per reason (PD-135).
 */
final readonly class AddIngredientsResult
{
    public function __construct(
        public int $added,
        public int $alreadyInList,
        public int $unavailable,
    ) {
    }
}
