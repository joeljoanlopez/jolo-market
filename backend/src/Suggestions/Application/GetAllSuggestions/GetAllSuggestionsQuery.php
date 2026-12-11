<?php

declare(strict_types=1);

namespace App\Suggestions\Application\GetAllSuggestions;

final readonly class GetAllSuggestionsQuery
{
    /**
     * @param string $state open or closed
     * @param int    $page  from 1
     */
    public function __construct(public string $actorId, public string $state, public int $page)
    {
    }
}
