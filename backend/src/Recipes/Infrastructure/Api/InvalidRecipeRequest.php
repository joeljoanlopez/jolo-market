<?php

declare(strict_types=1);

namespace App\Recipes\Infrastructure\Api;

use App\Shared\Domain\Exception\InvalidArgument;

final class InvalidRecipeRequest extends InvalidArgument
{
    public static function wrongType(string $field, string $type): self
    {
        return new self(\sprintf('The field "%s" must be %s.', $field, $type));
    }
}
