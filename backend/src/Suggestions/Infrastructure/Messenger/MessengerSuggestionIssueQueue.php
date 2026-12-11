<?php

declare(strict_types=1);

namespace App\Suggestions\Infrastructure\Messenger;

use App\Suggestions\Application\RewriteIssue\RewriteSuggestionIssueCommand;
use App\Suggestions\Application\SuggestionIssueQueue;
use App\Suggestions\Domain\ValueObject\SuggestionId;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Queues the rewrite on the suggestions transport (config/packages/messenger.yaml); the worker runs it (PD-214).
 */
final readonly class MessengerSuggestionIssueQueue implements SuggestionIssueQueue
{
    public function __construct(private MessageBusInterface $bus)
    {
    }

    public function requestRewrite(SuggestionId $id): void
    {
        $this->bus->dispatch(new RewriteSuggestionIssueCommand($id->value()));
    }
}
