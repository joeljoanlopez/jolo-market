<?php

declare(strict_types=1);

namespace App\Suggestions\Infrastructure\Messenger;

use App\Suggestions\Application\RewriteIssue\RewriteSuggestionIssueCommand;
use App\Suggestions\Application\SuggestionIssueQueue;
use App\Suggestions\Application\SuggestionIssueQueueUnavailable;
use App\Suggestions\Domain\ValueObject\SuggestionId;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Queues the rewrite on the suggestions transport (config/packages/messenger.yaml); the worker runs it (PD-214).
 * A transport that cannot take it is unavailable (PD-230).
 */
final readonly class MessengerSuggestionIssueQueue implements SuggestionIssueQueue
{
    public function __construct(private MessageBusInterface $bus)
    {
    }

    public function requestRewrite(SuggestionId $id): void
    {
        try {
            $this->bus->dispatch(new RewriteSuggestionIssueCommand($id->value()));
        } catch (ExceptionInterface $exception) {
            throw SuggestionIssueQueueUnavailable::because($exception::class);
        }
    }
}
