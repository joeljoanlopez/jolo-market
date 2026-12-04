<?php

declare(strict_types=1);

namespace App\Recipes\Domain\Model;

use App\Shared\Domain\Exception\InvalidArgument;

/**
 * PD-132: a recipe has at most 50 ingredients.
 */
final class TooManyIngredients extends InvalidArgument
{
    public static function limit(int $max): self
    {
        return new self(\sprintf('A recipe has at most %d ingredients.', $max));
    }
}
