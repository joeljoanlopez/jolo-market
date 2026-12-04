<?php

declare(strict_types=1);

namespace App\Recipes\Application;

/**
 * How many ingredients were added to the list, and how many were skipped per reason (PD-135).
 */
final readonly class AddedToList
{
    public function __construct(
        public int $added,
        public int $alreadyInList,
        public int $unavailable,
    ) {
    }
}
