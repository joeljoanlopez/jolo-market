<?php

declare(strict_types=1);

namespace App\Recipes\Domain\Model;

use App\Shared\Domain\Exception\Conflict;

/**
 * Only someone who follows the recipe by link can stop following it or be removed; a member who
 * reaches it only through a list cannot (PD-139).
 */
final class NotARecipient extends Conflict
{
    public static function withId(string $userId): self
    {
        return new self(\sprintf('User "%s" does not follow this recipe by link.', $userId));
    }
}
