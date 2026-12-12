<?php

declare(strict_types=1);

namespace App\Tests\Support\Suggestions;

use App\Suggestions\Application\SuggestionIssueQueue;
use App\Suggestions\Application\SuggestionIssueQueueUnavailable;
use App\Suggestions\Domain\ValueObject\SuggestionId;

final class InMemorySuggestionIssueQueue implements SuggestionIssueQueue
{
    /** @var list<string> */
    public array $requested = [];
    private bool $failing = false;

    public function failFromNowOn(): void
    {
        $this->failing = true;
    }

    public function requestRewrite(SuggestionId $id): void
    {
        if ($this->failing) {
            throw SuggestionIssueQueueUnavailable::because('the fake is failing');
        }
        $this->requested[] = $id->value();
    }
}
