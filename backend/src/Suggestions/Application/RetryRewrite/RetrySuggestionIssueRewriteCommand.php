<?php

declare(strict_types=1);

namespace App\Suggestions\Application\RetryRewrite;

final readonly class RetrySuggestionIssueRewriteCommand
{
    public function __construct(public string $actorId, public string $suggestionId)
    {
    }
}
