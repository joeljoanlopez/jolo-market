<?php

declare(strict_types=1);

namespace App\Recipes\Domain\ValueObject;

use App\Shared\Domain\Exception\InvalidArgument;

final class InvalidRecipeName extends InvalidArgument
{
    public static function length(int $max): self
    {
        return new self(\sprintf('A recipe name must have 1 to %d characters.', $max));
    }
}
