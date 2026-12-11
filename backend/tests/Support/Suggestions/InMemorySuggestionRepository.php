<?php

declare(strict_types=1);

namespace App\Tests\Support\Suggestions;

use App\Shared\Domain\ValueObject\UserId;
use App\Suggestions\Domain\Model\Suggestion;
use App\Suggestions\Domain\Port\SuggestionRepository;
use App\Suggestions\Domain\ValueObject\SuggestionId;

final class InMemorySuggestionRepository implements SuggestionRepository
{
    /** @var array<string, Suggestion> */
    private array $suggestions = [];

    public function save(Suggestion $suggestion): void
    {
        $this->suggestions[$suggestion->id()->value()] = clone $suggestion;
    }

    public function find(SuggestionId $id): ?Suggestion
    {
        $found = $this->suggestions[$id->value()] ?? null;

        return null === $found ? null : clone $found;
    }

    public function byAuthor(UserId $authorId): array
    {
        $mine = array_values(array_filter($this->suggestions, static fn (Suggestion $s): bool => $s->authorId()->equals($authorId)));
        usort($mine, static fn (Suggestion $a, Suggestion $b): int => [$b->createdAt(), $b->id()->value()] <=> [$a->createdAt(), $a->id()->value()]);

        return array_map(static fn (Suggestion $s): Suggestion => clone $s, $mine);
    }

    public function byIssueNumbers(array $numbers): array
    {
        return array_values(array_map(
            static fn (Suggestion $s): Suggestion => clone $s,
            array_filter($this->suggestions, static fn (Suggestion $s): bool => \in_array($s->issue()->number(), $numbers, true)),
        ));
    }

    public function count(): int
    {
        return \count($this->suggestions);
    }
}
