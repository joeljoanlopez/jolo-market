<?php

declare(strict_types=1);

namespace App\Recipes\Domain\Model;

use App\Shared\Domain\Exception\NotFound;

final class IngredientNotFound extends NotFound
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('Ingredient "%s" was not found.', $id));
    }
}
