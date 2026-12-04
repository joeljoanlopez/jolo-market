<?php

declare(strict_types=1);

namespace App\Recipes\Domain\Model;

use App\Shared\Domain\Exception\NotFound;

final class RecipientNotFound extends NotFound
{
    public static function withId(string $userId): self
    {
        return new self(\sprintf('User "%s" does not follow this recipe.', $userId));
    }
}
