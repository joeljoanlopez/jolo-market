<?php

declare(strict_types=1);

namespace App\Suggestions\Domain\Port;

use App\Shared\Domain\ValueObject\UserId;
use App\Suggestions\Domain\Model\Suggestion;
use App\Suggestions\Domain\ValueObject\SuggestionId;

interface SuggestionRepository
{
    public function save(Suggestion $suggestion): void;

    public function find(SuggestionId $id): ?Suggestion;

    /**
     * @return list<Suggestion> newest first
     */
    public function byAuthor(UserId $authorId): array;

    /**
     * @param list<int> $numbers
     *
     * @return list<Suggestion> the suggestions that opened these issues
     */
    public function byIssueNumbers(array $numbers): array;
}
