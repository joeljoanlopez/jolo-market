<?php

declare(strict_types=1);

namespace App\Recipes\Domain\Port;

use App\Shared\Domain\Exception\Conflict;

/**
 * Someone else saved the recipe first. The application retries the operation on a fresh copy
 * (PD-43), so a user sees it only when the recipe keeps changing under every retry.
 */
final class RecipeChangedConcurrently extends Conflict
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('Recipe "%s" changed while it was being saved. Try again.', $id));
    }
}
