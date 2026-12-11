<?php

declare(strict_types=1);

namespace App\Suggestions\Domain\Model;

use App\Shared\Domain\ValueObject\UserId;
use App\Suggestions\Domain\ValueObject\IssueReference;
use App\Suggestions\Domain\ValueObject\SuggestionId;
use App\Suggestions\Domain\ValueObject\SuggestionText;
use App\Suggestions\Domain\ValueObject\SuggestionType;

/**
 * A suggestion a user sent (PD-204). It is stored only once its GitHub issue is open (PD-208), so it
 * always has one. The author lives only here, never in the issue (PD-204). Without a type it is
 * "Sin tipo" (PD-207) until the issue AI decides one (PD-214).
 */
final class Suggestion
{
    private function __construct(
        private readonly SuggestionId $id,
        private readonly UserId $authorId,
        private readonly SuggestionText $text,
        private ?SuggestionType $type,
        private IssueReference $issue,
        private readonly \DateTimeImmutable $createdAt,
    ) {
    }

    public static function submit(SuggestionId $id, UserId $authorId, SuggestionText $text, ?SuggestionType $type, IssueReference $issue, \DateTimeImmutable $now): self
    {
        return new self($id, $authorId, $text, $type, $issue, $now);
    }

    /**
     * Rebuilds a stored suggestion. Only persistence adapters call it.
     */
    public static function reconstitute(SuggestionId $id, UserId $authorId, SuggestionText $text, ?SuggestionType $type, IssueReference $issue, \DateTimeImmutable $createdAt): self
    {
        return new self($id, $authorId, $text, $type, $issue, $createdAt);
    }

    /**
     * The issue AI rewrote the issue from a template (PD-210, PD-214). The type the user chose stays.
     */
    public function issueRewritten(string $title, SuggestionType $type): void
    {
        $this->issue = $this->issue->withTitle($title);
        $this->type ??= $type;
    }

    public function id(): SuggestionId
    {
        return $this->id;
    }

    public function authorId(): UserId
    {
        return $this->authorId;
    }

    public function text(): SuggestionText
    {
        return $this->text;
    }

    public function type(): ?SuggestionType
    {
        return $this->type;
    }

    public function issue(): IssueReference
    {
        return $this->issue;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
