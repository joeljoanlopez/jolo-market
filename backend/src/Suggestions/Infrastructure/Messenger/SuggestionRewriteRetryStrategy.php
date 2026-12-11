<?php

declare(strict_types=1);

namespace App\Suggestions\Infrastructure\Messenger;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Retry\MultiplierRetryStrategy;
use Symfony\Component\Messenger\Retry\RetryStrategyInterface;

/**
 * Retries of the suggestions transport (PD-224): 3 more tries, the first after ISSUE_AI_RETRY_DELAY_SECONDS
 * (PD-233) and each next one after twice the wait (1, 2 and 4 minutes by default), without jitter.
 */
final readonly class SuggestionRewriteRetryStrategy implements RetryStrategyInterface
{
    public const int MAX_RETRIES = 3;

    private MultiplierRetryStrategy $strategy;

    public function __construct(int $firstDelaySeconds)
    {
        $this->strategy = new MultiplierRetryStrategy(self::MAX_RETRIES, $firstDelaySeconds * 1000, 2, 0, 0.0);
    }

    public function isRetryable(Envelope $message, ?\Throwable $throwable = null): bool
    {
        return $this->strategy->isRetryable($message, $throwable);
    }

    public function getWaitingTime(Envelope $message, ?\Throwable $throwable = null): int
    {
        return $this->strategy->getWaitingTime($message, $throwable);
    }
}
