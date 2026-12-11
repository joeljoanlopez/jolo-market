<?php

declare(strict_types=1);

namespace App\Suggestions\Application\RewriteIssue;

final readonly class RewriteSuggestionIssueCommand
{
    public function __construct(public string $suggestionId)
    {
    }
}
