<?php

declare(strict_types=1);

namespace App\Tests\Unit\Suggestions\Application;

use App\Suggestions\Application\IssueWriter;
use App\Suggestions\Application\RewriteIssue\RewriteSuggestionIssueCommand;
use App\Suggestions\Application\RewriteIssue\RewriteSuggestionIssueHandler;
use App\Suggestions\Application\SubmitSuggestion\SubmitSuggestionCommand;
use App\Suggestions\Application\SubmitSuggestion\SubmitSuggestionHandler;
use App\Suggestions\Application\SubmitSuggestion\SubmittedSuggestion;
use App\Suggestions\Domain\Model\Suggestion;
use App\Suggestions\Domain\ValueObject\SuggestionId;
use App\Tests\Support\FixedClock;
use App\Tests\Support\SequentialIdGenerator;
use App\Tests\Support\Suggestions\InMemoryIssueTracker;
use App\Tests\Support\Suggestions\InMemorySuggestionIssueQueue;
use App\Tests\Support\Suggestions\InMemorySuggestionRepository;
use App\Tests\Support\Suggestions\InMemorySuggestionUserDirectory;
use PHPUnit\Framework\TestCase;

abstract class SuggestionHandlersTestCase extends TestCase
{
    protected const string MARIA = '0192f3a4-7b1c-7d2e-8f30-000000000001';
    protected const string JOAN = '0192f3a4-7b1c-7d2e-8f30-000000000002';
    protected const string ADMIN = '0192f3a4-7b1c-7d2e-8f30-000000000009';

    protected InMemoryIssueTracker $tracker;
    protected InMemorySuggestionRepository $suggestions;
    protected InMemorySuggestionIssueQueue $queue;
    protected InMemorySuggestionUserDirectory $directory;
    protected SequentialIdGenerator $ids;
    protected FixedClock $clock;

    protected function setUp(): void
    {
        $this->tracker = new InMemoryIssueTracker();
        $this->suggestions = new InMemorySuggestionRepository();
        $this->queue = new InMemorySuggestionIssueQueue();
        $this->directory = new InMemorySuggestionUserDirectory([self::MARIA => 'maria', self::JOAN => 'joan', self::ADMIN => 'admin'], [self::ADMIN]);
        $this->ids = new SequentialIdGenerator();
        $this->clock = FixedClock::at('2026-12-11 10:00:00');
    }

    protected function submit(string $text = 'Quiero ver las ofertas de la semana', ?string $type = null, string $author = self::MARIA): SubmittedSuggestion
    {
        return (new SubmitSuggestionHandler($this->tracker, $this->suggestions, $this->queue, $this->ids, $this->clock))(new SubmitSuggestionCommand($author, $text, $type));
    }

    protected function rewrite(string $suggestionId, IssueWriter $writer, bool $lastAttempt = false): void
    {
        $command = new RewriteSuggestionIssueCommand($suggestionId);
        (new RewriteSuggestionIssueHandler($this->suggestions, $writer, $this->tracker))($lastAttempt ? $command->asLastAttempt() : $command);
    }

    protected function suggestion(string $id): Suggestion
    {
        return $this->suggestions->find(SuggestionId::fromString($id)) ?? throw new \LogicException('No suggestion '.$id.'.');
    }
}
