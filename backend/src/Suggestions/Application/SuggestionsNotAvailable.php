<?php

declare(strict_types=1);

namespace App\Suggestions\Application;

use App\Shared\Domain\Exception\NotFound;

/**
 * GitHub is not configured, so there are no suggestions (PD-205).
 */
final class SuggestionsNotAvailable extends NotFound
{
    public static function create(): self
    {
        return new self('Suggestions are not available.');
    }
}
