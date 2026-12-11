<?php

declare(strict_types=1);

namespace App\Suggestions\Domain\ValueObject;

use App\Shared\Domain\Exception\InvalidArgument;

final class InvalidSuggestionText extends InvalidArgument
{
    public static function length(int $min, int $max): self
    {
        return new self(\sprintf('A suggestion must have %d to %d characters.', $min, $max));
    }
}
