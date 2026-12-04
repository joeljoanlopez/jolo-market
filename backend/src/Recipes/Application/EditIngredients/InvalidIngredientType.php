<?php

declare(strict_types=1);

namespace App\Recipes\Application\EditIngredients;

use App\Shared\Domain\Exception\InvalidArgument;

final class InvalidIngredientType extends InvalidArgument
{
    public static function create(): self
    {
        return new self('An ingredient type must be "text" or "product".');
    }
}
