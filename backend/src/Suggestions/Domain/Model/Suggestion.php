<?php

declare(strict_types=1);

namespace App\Suggestions\Domain\Model;

use App\Shared\Domain\ValueObject\UserId;
use App\Suggestions\Domain\ValueObject\IssueReference;
use App\Suggestions\Domain\ValueObject\RewriteStatus;
use App\Suggestions\Domain\ValueObject\SuggestionId;
use App\Suggestions\Domain\ValueObject\SuggestionText;
use App\Suggestions\Domain\ValueObject\SuggestionType;

/**
 * A suggestion a user sent (PD-204). It is stored only once its GitHub issue is open (PD-208), so it
 * always has one. The author lives only here, never in the issue (PD-204). Without a type it is
 * "Sin tipo" (PD-207) until the issue AI decides one (PD-214). The issue AI's rewrite is rewriting from
 * the moment it is sent or retried until it is rewritten or failed (PD-225).
 */
final class Suggestion
{
    /**
     * The worst case of the automatic retries of PD-224 with margin: longer than this reads as failed (PD-225).
     */
    public const int REWRITE_TIMEOUT_MINUTES = 45;

    private function __construct(
        private readonly SuggestionId $id,
        private readonly UserId $authorId,
        private readonly SuggestionText $text,
        private ?SuggestionType $type,
        private IssueReference $issue,
        private readonly \DateTimeImmutable $createdAt,
        private RewriteStatus $rewriteStatus,
        private \DateTimeImmutable $rewriteStartedAt,
    ) {
    }

    public static function submit(SuggestionId $id, UserId $authorId, SuggestionText $text, ?SuggestionType $type, IssueReference $issue, \DateTimeImmutable $now): self
    {
        return new self($id, $authorId, $text, $type, $issue, $now, RewriteStatus::Rewriting, $now);
    }

    /**
     * Rebuilds a stored suggestion. Only persistence adapters call it.
     */
    public static function reconstitute(
        SuggestionId $id,
        UserId $authorId,
        SuggestionText $text,
        ?SuggestionType $type,
        IssueReference $issue,
        \DateTimeImmutable $createdAt,
        RewriteStatus $rewriteStatus,
        \DateTimeImmutable $rewriteStartedAt,
    ): self {
        return new self($id, $authorId, $text, $type, $issue, $createdAt, $rewriteStatus, $rewriteStartedAt);
    }

    /**
     * The issue AI rewrote the issue from a template (PD-210, PD-214). The type the user chose stays.
     */
    public function issueRewritten(string $title, SuggestionType $type): void
    {
        $this->issue = $this->issue->withTitle($title);
        $this->type ??= $type;
        $this->rewriteStatus = RewriteStatus::Rewritten;
    }

    /**
     * The last automatic try of the issue AI failed, or the edit of the issue did (PD-224). The issue stays plain.
     */
    public function rewriteFailed(): void
    {
        $this->rewriteStatus = RewriteStatus::Failed;
    }

    /**
     * "Reintentar" (PD-226): only a failed rewrite, including one stuck rewriting too long, starts again.
     *
     * @throws RewriteNotRetryable
     */
    public function retryRewrite(\DateTimeImmutable $now): void
    {
        if (RewriteStatus::Failed !== $this->rewriteStatus($now)) {
            throw RewriteNotRetryable::create();
        }
        $this->rewriteStatus = RewriteStatus::Rewriting;
        $this->rewriteStartedAt = $now;
    }

    /**
     * The status as shown at $now: a rewrite running for more than REWRITE_TIMEOUT_MINUTES is failed (PD-225).
     */
    public function rewriteStatus(\DateTimeImmutable $now): RewriteStatus
    {
        $deadline = $this->rewriteStartedAt->modify(\sprintf('+%d minutes', self::REWRITE_TIMEOUT_MINUTES));
        if (RewriteStatus::Rewriting === $this->rewriteStatus && $now > $deadline) {
            return RewriteStatus::Failed;
        }

        return $this->rewriteStatus;
    }

    /**
     * The status as stored, without the timeout of rewriteStatus(). Only persistence adapters read it.
     */
    public function storedRewriteStatus(): RewriteStatus
    {
        return $this->rewriteStatus;
    }

    public function rewriteStartedAt(): \DateTimeImmutable
    {
        return $this->rewriteStartedAt;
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
