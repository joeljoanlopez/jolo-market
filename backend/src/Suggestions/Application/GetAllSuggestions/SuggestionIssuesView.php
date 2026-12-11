<?php

declare(strict_types=1);

namespace App\Suggestions\Application\GetAllSuggestions;

final readonly class SuggestionIssuesView
{
    /**
     * @param list<SuggestionIssueView> $items
     */
    public function __construct(public array $items, public bool $hasMore)
    {
    }
}
