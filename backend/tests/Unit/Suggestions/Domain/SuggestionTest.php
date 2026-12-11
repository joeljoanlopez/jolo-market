<?php

declare(strict_types=1);

namespace App\Tests\Unit\Suggestions\Domain;

use App\Shared\Domain\ValueObject\UserId;
use App\Suggestions\Domain\Model\Suggestion;
use App\Suggestions\Domain\ValueObject\IssueReference;
use App\Suggestions\Domain\ValueObject\SuggestionId;
use App\Suggestions\Domain\ValueObject\SuggestionText;
use App\Suggestions\Domain\ValueObject\SuggestionType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SuggestionTest extends TestCase
{
    private const string ID = '0193cccc-0000-7000-8000-000000000001';
    private const string MARIA = '0192f3a4-7b1c-7d2e-8f30-000000000001';

    #[Test]
    public function a_submitted_suggestion_keeps_its_author_text_type_issue_and_time(): void
    {
        $now = new \DateTimeImmutable('2026-12-11 10:00:00');

        $suggestion = $this->submit(SuggestionType::Bug, $now);

        self::assertSame(self::ID, $suggestion->id()->value());
        self::assertSame(self::MARIA, $suggestion->authorId()->value());
        self::assertSame('La búsqueda falla con tildes', $suggestion->text()->value());
        self::assertSame(SuggestionType::Bug, $suggestion->type());
        self::assertSame(112, $suggestion->issue()->number());
        self::assertEquals($now, $suggestion->createdAt());
    }

    #[Test]
    public function a_suggestion_may_have_no_type(): void
    {
        self::assertNull($this->submit(null)->type());
    }

    #[Test]
    public function a_rewritten_issue_changes_the_title_and_gives_the_ai_type_to_a_suggestion_without_type(): void
    {
        $suggestion = $this->submit(null);

        $suggestion->issueRewritten('[Bug]: Tildes en la búsqueda', SuggestionType::Bug);

        self::assertSame('[Bug]: Tildes en la búsqueda', $suggestion->issue()->title());
        self::assertSame(SuggestionType::Bug, $suggestion->type());
    }

    #[Test]
    public function a_rewritten_issue_keeps_the_type_the_user_chose(): void
    {
        $suggestion = $this->submit(SuggestionType::Change);

        $suggestion->issueRewritten('[Cambio]: Tildes', SuggestionType::Change);

        self::assertSame(SuggestionType::Change, $suggestion->type());
    }

    private function submit(?SuggestionType $type, ?\DateTimeImmutable $now = null): Suggestion
    {
        return Suggestion::submit(
            SuggestionId::fromString(self::ID),
            UserId::fromString(self::MARIA),
            SuggestionText::fromString('La búsqueda falla con tildes'),
            $type,
            IssueReference::of(112, 'https://github.com/acme/market/issues/112', 'La búsqueda falla con tildes'),
            $now ?? new \DateTimeImmutable('2026-12-11 10:00:00'),
        );
    }
}
