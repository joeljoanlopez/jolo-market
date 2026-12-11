<?php

declare(strict_types=1);

namespace App\Tests\Integration\Suggestions\Infrastructure\Messenger;

use App\Suggestions\Application\RewriteIssue\RewriteSuggestionIssueCommand;
use PHPUnit\Framework\Attributes\Test;
use Psr\Container\ContainerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Retry\RetryStrategyInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;

/**
 * E27.6: the worker retries a failed rewrite 3 times, after 1, 2 and 4 minutes (PD-224, PD-233), and tells
 * the handler which try is the last one.
 */
final class SuggestionRewriteRetriesTest extends KernelTestCase
{
    private const string SUGGESTION = '0193dddd-0000-7000-8000-000000000001';

    #[Test]
    public function a_failed_rewrite_is_retried_after_1_2_and_4_minutes_and_then_no_more(): void
    {
        $strategy = $this->strategy('suggestions');

        self::assertSame([60_000, 120_000, 240_000], array_map(fn (int $retries): int => $strategy->getWaitingTime($this->tried($retries)), [0, 1, 2]));
        self::assertTrue($strategy->isRetryable($this->tried(2)));
        self::assertFalse($strategy->isRetryable($this->tried(3)));
    }

    #[Test]
    public function receipts_keep_their_own_retries(): void
    {
        $strategy = $this->strategy('receipts');

        // Symfony adds up to 10 % of jitter to these delays.
        foreach ([0 => 5_000, 1 => 15_000, 2 => 45_000] as $retries => $delay) {
            self::assertEqualsWithDelta($delay, $strategy->getWaitingTime($this->tried($retries)), $delay / 10);
        }
        self::assertTrue($strategy->isRetryable($this->tried(2)));
        self::assertFalse($strategy->isRetryable($this->tried(3)));
    }

    #[Test]
    public function the_worker_marks_the_last_try_of_a_rewrite(): void
    {
        self::assertTrue($this->handled(3)->lastAttempt);
    }

    #[Test]
    public function the_earlier_tries_are_not_the_last(): void
    {
        self::assertFalse($this->handled(0)->lastAttempt);
        self::assertFalse($this->handled(2)->lastAttempt);
    }

    /**
     * Runs the rewrite as the worker does after $retries retries. GitHub is not configured in the tests, so
     * the handler does nothing.
     */
    private function handled(int $retries): RewriteSuggestionIssueCommand
    {
        self::bootKernel();
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        $message = $bus->dispatch($this->tried($retries)->with(new ReceivedStamp('suggestions')))->getMessage();

        self::assertInstanceOf(RewriteSuggestionIssueCommand::class, $message);

        return $message;
    }

    private function strategy(string $transport): RetryStrategyInterface
    {
        self::bootKernel();
        $locator = self::getContainer()->get('test.messenger.retry_strategy_locator');
        self::assertInstanceOf(ContainerInterface::class, $locator);
        $strategy = $locator->get($transport);
        self::assertInstanceOf(RetryStrategyInterface::class, $strategy);

        return $strategy;
    }

    private function tried(int $retries): Envelope
    {
        $envelope = new Envelope(new RewriteSuggestionIssueCommand(self::SUGGESTION));

        return 0 === $retries ? $envelope : $envelope->with(new RedeliveryStamp($retries));
    }
}
