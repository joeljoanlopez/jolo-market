<?php

declare(strict_types=1);

namespace App\Suggestions\Application\GetAllSuggestions;

use App\Shared\Domain\Exception\NotFound;

/**
 * Only admins see every suggestion; anyone else is told it does not exist (PD-15, PD-212).
 */
final class AllSuggestionsNotFound extends NotFound
{
    public static function create(): self
    {
        return new self('Not found.');
    }
}
