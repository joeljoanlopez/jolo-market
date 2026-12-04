<?php

declare(strict_types=1);

namespace App\Recipes\Application;

use App\Shared\Domain\Exception\NotFound;

/**
 * A list the actor does not own and has not joined, or that does not exist (PD-15, PD-138).
 */
final class RecipeListNotFound extends NotFound
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('Shopping list "%s" was not found.', $id));
    }
}
