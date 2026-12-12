<?php

declare(strict_types=1);

namespace App\Suggestions\Application;

use App\Suggestions\Domain\ValueObject\SuggestionId;

/**
 * Asks the worker to have the issue AI rewrite a suggestion's issue (PD-214, PD-226).
 */
interface SuggestionIssueQueue
{
    /**
     * @throws SuggestionIssueQueueUnavailable
     */
    public function requestRewrite(SuggestionId $id): void;
}
