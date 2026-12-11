<?php

declare(strict_types=1);

namespace App\Suggestions\Infrastructure\Messenger;

use App\Suggestions\Application\RewriteIssue\RewriteSuggestionIssueCommand;
use App\Suggestions\Application\RewriteIssue\RewriteSuggestionIssueHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Run by the worker (messenger:consume suggestions).
 */
#[AsMessageHandler]
final readonly class RewriteSuggestionIssueMessageHandler
{
    public function __construct(private RewriteSuggestionIssueHandler $rewrite)
    {
    }

    public function __invoke(RewriteSuggestionIssueCommand $command): void
    {
        ($this->rewrite)($command);
    }
}
