<?php

declare(strict_types=1);

namespace App\Suggestions\Application;

use App\Shared\Domain\Exception\Unavailable;

/**
 * The rewrite could not be queued for the worker (PD-230). A retry answers 502.
 */
final class SuggestionIssueQueueUnavailable extends Unavailable
{
    public static function because(string $reason): self
    {
        return new self('The issue rewrite could not be queued: '.$reason.'.');
    }
}
