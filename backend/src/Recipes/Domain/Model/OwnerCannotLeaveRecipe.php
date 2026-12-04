<?php

declare(strict_types=1);

namespace App\Recipes\Domain\Model;

use App\Shared\Domain\Exception\Conflict;

final class OwnerCannotLeaveRecipe extends Conflict
{
    public static function create(): self
    {
        return new self('The owner cannot stop following their own recipe; they can delete it.');
    }
}
