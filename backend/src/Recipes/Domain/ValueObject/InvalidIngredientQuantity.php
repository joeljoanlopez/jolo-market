<?php

declare(strict_types=1);

namespace App\Recipes\Domain\ValueObject;

use App\Shared\Domain\Exception\InvalidArgument;

final class InvalidIngredientQuantity extends InvalidArgument
{
    public static function outOfRange(int $min, int $max): self
    {
        return new self(\sprintf('An ingredient quantity must be a whole number from %d to %d.', $min, $max));
    }
}
