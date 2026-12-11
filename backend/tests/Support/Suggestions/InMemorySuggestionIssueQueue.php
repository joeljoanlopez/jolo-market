<?php

declare(strict_types=1);

namespace App\Tests\Support\Suggestions;

use App\Suggestions\Application\SuggestionIssueQueue;
use App\Suggestions\Domain\ValueObject\SuggestionId;

final class InMemorySuggestionIssueQueue implements SuggestionIssueQueue
{
    /** @var list<string> */
    public array $requested = [];

    public function requestRewrite(SuggestionId $id): void
    {
        $this->requested[] = $id->value();
    }
}
