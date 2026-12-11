<?php

declare(strict_types=1);

namespace App\Tests\Unit\Suggestions\Application;

use App\Suggestions\Application\IssueTrackerUnavailable;
use App\Suggestions\Application\SubmitSuggestion\InvalidSuggestionType;
use App\Suggestions\Application\SubmitSuggestion\SubmitSuggestionCommand;
use App\Suggestions\Application\SubmitSuggestion\SubmitSuggestionHandler;
use App\Suggestions\Application\SuggestionsNotAvailable;
use App\Suggestions\Domain\ValueObject\InvalidSuggestionText;
use App\Suggestions\Domain\ValueObject\SuggestionType;
use App\Tests\Support\Suggestions\InMemoryIssueTracker;
use PHPUnit\Framework\Attributes\Test;

final class SubmitSuggestionHandlerTest extends SuggestionHandlersTestCase
{
    #[Test]
    public function it_opens_an_untemplated_issue_at_once_and_stores_the_suggestion_with_its_author_and_issue(): void
    {
        $submitted = $this->submit('  Quiero ver las ofertas de la semana  ', 'feature');

        $suggestion = $this->suggestion($submitted->id);
        self::assertSame(self::MARIA, $suggestion->authorId()->value());
        self::assertSame('Quiero ver las ofertas de la semana', $suggestion->text()->value());
        self::assertSame(SuggestionType::Feature, $suggestion->type());
        self::assertSame(100, $suggestion->issue()->number());
        self::assertSame(InMemoryIssueTracker::URL.'100', $submitted->issueUrl);
        self::assertSame('Quiero ver las ofertas de la semana', $suggestion->issue()->title());
        self::assertEquals($this->clock->now(), $suggestion->createdAt());
        self::assertSame(['enhancement'], $this->tracker->draft(100)->labels());
        self::assertSame('Quiero ver las ofertas de la semana', $this->tracker->draft(100)->body());
    }

    #[Test]
    public function a_suggestion_without_a_type_is_untyped_and_labelled_suggestion(): void
    {
        $submitted = $this->submit();

        self::assertNull($this->suggestion($submitted->id)->type());
        self::assertSame(['suggestion'], $this->tracker->draft(100)->labels());
    }

    #[Test]
    public function it_asks_for_the_issue_to_be_rewritten_by_the_ai(): void
    {
        $submitted = $this->submit();

        self::assertSame([$submitted->id], $this->queue->requested);
    }

    #[Test]
    public function the_issue_never_contains_the_author(): void
    {
        $this->submit('Una sugerencia de maria sin más', null, self::JOAN);

        $draft = $this->tracker->draft(100);
        self::assertStringNotContainsString(self::JOAN, $draft->title().$draft->body());
        self::assertStringNotContainsString('joan', $draft->title().$draft->body());
    }

    #[Test]
    public function a_github_failure_stores_nothing_and_queues_nothing(): void
    {
        $this->tracker->failFromNowOn();

        try {
            $this->submit();
            self::fail('The suggestion was sent.');
        } catch (IssueTrackerUnavailable) {
        }

        self::assertSame(0, $this->suggestions->count());
        self::assertSame([], $this->queue->requested);
    }

    #[Test]
    public function an_invalid_text_opens_no_issue(): void
    {
        try {
            $this->submit('Muy corto');
            self::fail('The suggestion was sent.');
        } catch (InvalidSuggestionText) {
        }

        self::assertSame([], $this->tracker->drafts);
    }

    #[Test]
    public function an_unknown_type_is_rejected(): void
    {
        $this->expectException(InvalidSuggestionType::class);

        $this->submit(type: 'question');
    }

    #[Test]
    public function without_github_suggestions_are_not_available(): void
    {
        $handler = new SubmitSuggestionHandler(InMemoryIssueTracker::notConfigured(), $this->suggestions, $this->queue, $this->ids, $this->clock);

        $this->expectException(SuggestionsNotAvailable::class);

        $handler(new SubmitSuggestionCommand(self::MARIA, 'Quiero ver las ofertas de la semana', null));
    }
}
