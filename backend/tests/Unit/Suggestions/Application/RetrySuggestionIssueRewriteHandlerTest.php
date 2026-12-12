<?php

declare(strict_types=1);

namespace App\Tests\Unit\Suggestions\Application;

use App\Suggestions\Application\IssueTrackerUnavailable;
use App\Suggestions\Application\IssueWriter;
use App\Suggestions\Application\RetryRewrite\IssueNotOpen;
use App\Suggestions\Application\RetryRewrite\RetrySuggestionIssueRewriteCommand;
use App\Suggestions\Application\RetryRewrite\RetrySuggestionIssueRewriteHandler;
use App\Suggestions\Application\RetryRewrite\SuggestionNotFound;
use App\Suggestions\Application\SuggestionIssueQueueUnavailable;
use App\Suggestions\Domain\Model\RewriteNotRetryable;
use App\Suggestions\Domain\ValueObject\RewriteStatus;
use App\Suggestions\Domain\ValueObject\SuggestionType;
use App\Tests\Support\Suggestions\InMemoryIssueWriter;
use PHPUnit\Framework\Attributes\Test;

final class RetrySuggestionIssueRewriteHandlerTest extends SuggestionHandlersTestCase
{
    private const string UNKNOWN = '0193ffff-0000-7000-8000-000000000099';

    #[Test]
    public function the_author_retries_a_failed_rewrite_which_is_queued_and_rewriting_from_now(): void
    {
        $id = $this->failedSuggestion();
        $this->clock->advance(new \DateInterval('PT2H'));

        $this->retry(self::MARIA, $id);

        self::assertSame([$id, $id], $this->queue->requested);
        self::assertSame(RewriteStatus::Rewriting, $this->suggestion($id)->rewriteStatus($this->clock->now()));
        self::assertEquals($this->clock->now(), $this->suggestion($id)->rewriteStartedAt());
    }

    #[Test]
    public function an_admin_retries_anyone_s_suggestion(): void
    {
        $id = $this->failedSuggestion();

        $this->retry(self::ADMIN, $id);

        self::assertSame(RewriteStatus::Rewriting, $this->suggestion($id)->rewriteStatus($this->clock->now()));
    }

    #[Test]
    public function another_user_is_told_it_does_not_exist(): void
    {
        $id = $this->failedSuggestion();

        $this->expectException(SuggestionNotFound::class);

        $this->retry(self::JOAN, $id);
    }

    #[Test]
    public function an_unknown_suggestion_is_not_found(): void
    {
        $this->expectException(SuggestionNotFound::class);

        $this->retry(self::MARIA, self::UNKNOWN);
    }

    #[Test]
    public function without_the_issue_ai_there_is_nothing_to_retry(): void
    {
        $id = $this->failedSuggestion();

        $this->expectException(SuggestionNotFound::class);

        $this->retry(self::MARIA, $id, InMemoryIssueWriter::notConfigured());
    }

    #[Test]
    public function a_rewriting_suggestion_cannot_be_retried(): void
    {
        $id = $this->submit()->id;

        $this->expectException(RewriteNotRetryable::class);

        $this->retry(self::MARIA, $id);
    }

    #[Test]
    public function a_rewritten_suggestion_cannot_be_retried(): void
    {
        $id = $this->submit()->id;
        $this->rewrite($id, new InMemoryIssueWriter(SuggestionType::Bug, 'Tildes'));

        $this->expectException(RewriteNotRetryable::class);

        $this->retry(self::MARIA, $id);
    }

    #[Test]
    public function a_suggestion_whose_issue_is_closed_cannot_be_retried(): void
    {
        $id = $this->failedSuggestion();
        $this->tracker->close(100);

        $this->expectException(IssueNotOpen::class);

        $this->retry(self::MARIA, $id);
    }

    #[Test]
    public function a_suggestion_whose_issue_was_deleted_cannot_be_retried(): void
    {
        $id = $this->failedSuggestion();
        $this->tracker->delete(100);

        try {
            $this->retry(self::MARIA, $id);
            self::fail('A deleted issue cannot be rewritten.');
        } catch (IssueNotOpen) {
        }

        self::assertSame([$id], $this->queue->requested);
        self::assertSame(RewriteStatus::Failed, $this->suggestion($id)->rewriteStatus($this->clock->now()));
    }

    #[Test]
    public function when_github_cannot_say_whether_the_issue_is_open_nothing_is_queued(): void
    {
        $id = $this->failedSuggestion();
        $this->tracker->failFromNowOn();

        try {
            $this->retry(self::MARIA, $id);
            self::fail('GitHub failing must reach the caller.');
        } catch (IssueTrackerUnavailable) {
        }

        self::assertSame([$id], $this->queue->requested);
        self::assertSame(RewriteStatus::Failed, $this->suggestion($id)->rewriteStatus($this->clock->now()));
    }

    #[Test]
    public function when_the_retry_cannot_be_queued_the_suggestion_stays_failed(): void
    {
        $id = $this->failedSuggestion();
        $this->queue->failFromNowOn();

        try {
            $this->retry(self::MARIA, $id);
            self::fail('The queue failing must reach the caller.');
        } catch (SuggestionIssueQueueUnavailable) {
        }

        self::assertSame(RewriteStatus::Failed, $this->suggestion($id)->rewriteStatus($this->clock->now()));
    }

    /**
     * Sent by Maria; its issue is 100, open; the last automatic try failed.
     */
    private function failedSuggestion(): string
    {
        $id = $this->submit()->id;
        $this->rewrite($id, InMemoryIssueWriter::failing(), lastAttempt: true);

        return $id;
    }

    private function retry(string $actorId, string $suggestionId, ?IssueWriter $writer = null): void
    {
        $handler = new RetrySuggestionIssueRewriteHandler($this->suggestions, $this->tracker, $writer ?? new InMemoryIssueWriter(SuggestionType::Bug, 'Tildes'), $this->queue, $this->directory, $this->clock);
        $handler(new RetrySuggestionIssueRewriteCommand($actorId, $suggestionId));
    }
}
