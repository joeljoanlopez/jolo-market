<?php

declare(strict_types=1);

namespace App\Suggestions\Application\RetryRewrite;

use App\Shared\Domain\Exception\NotFound;

/**
 * An unknown suggestion, someone else's for a user who is not an admin (PD-15), or no issue AI to retry with
 * (PD-227): it does not exist for the actor.
 */
final class SuggestionNotFound extends NotFound
{
    public static function create(): self
    {
        return new self('Suggestion not found.');
    }
}
