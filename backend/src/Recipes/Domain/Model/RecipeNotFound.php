<?php

declare(strict_types=1);

namespace App\Recipes\Domain\Model;

use App\Shared\Domain\Exception\NotFound;

/**
 * Also thrown when the actor may not see the recipe, or may not do an owner-only action on it:
 * the API never reveals that a recipe exists (PD-15, PD-136).
 */
final class RecipeNotFound extends NotFound
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('Recipe "%s" was not found.', $id));
    }
}
