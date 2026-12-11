<?php

declare(strict_types=1);

namespace App\Suggestions\Application\GetMySuggestions;

final readonly class GetMySuggestionsQuery
{
    public function __construct(public string $actorId)
    {
    }
}
