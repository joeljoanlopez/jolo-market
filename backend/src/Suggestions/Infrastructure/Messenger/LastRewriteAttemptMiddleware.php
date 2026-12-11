<?php

declare(strict_types=1);

namespace App\Suggestions\Infrastructure\Messenger;

use App\Suggestions\Application\RewriteIssue\RewriteSuggestionIssueCommand;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

/**
 * A handler cannot see how many times the worker tried a message, so this tells the rewrite when it runs its
 * last try (PD-224): a failure then makes the suggestion failed instead of reaching the retry strategy.
 */
final readonly class LastRewriteAttemptMiddleware implements MiddlewareInterface
{
    public function __construct(private SuggestionRewriteRetryStrategy $retries)
    {
    }

    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $message = $envelope->getMessage();
        if ($message instanceof RewriteSuggestionIssueCommand
            && null !== $envelope->last(ReceivedStamp::class)
            && !$this->retries->isRetryable($envelope)) {
            $envelope = new Envelope($message->asLastAttempt(), array_merge(...array_values($envelope->all())));
        }

        return $stack->next()->handle($envelope, $stack);
    }
}
