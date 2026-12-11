<?php

declare(strict_types=1);

namespace App\Suggestions\Application;

use App\Suggestions\Domain\ValueObject\SuggestionType;

/**
 * What the issue AI wrote (PD-210).
 */
final readonly class WrittenIssue
{
    /**
     * @param array<string, string|list<string>|null> $answers by template field id
     */
    public function __construct(public SuggestionType $type, public string $title, public array $answers)
    {
    }
}
