<?php

declare(strict_types=1);

namespace App\Tests\Support\Suggestions;

use App\Suggestions\Application\IssueWriter;
use App\Suggestions\Application\WrittenIssue;
use App\Suggestions\Domain\ValueObject\SuggestionText;
use App\Suggestions\Domain\ValueObject\SuggestionType;

/**
 * An issue AI with a canned answer. It keeps the chosen type, as the prompt asks the real one to.
 * Without an answer it behaves as failing.
 */
final class InMemoryIssueWriter implements IssueWriter
{
    /** @var list<array{string, ?SuggestionType}> */
    public array $calls = [];

    /**
     * @param array<string, string|list<string>|null> $answers
     */
    public function __construct(
        private readonly ?SuggestionType $type = null,
        private readonly string $title = '',
        private readonly array $answers = [],
        private readonly bool $configured = true,
    ) {
    }

    public static function failing(): self
    {
        return new self();
    }

    public static function notConfigured(): self
    {
        return new self(configured: false);
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function write(SuggestionText $text, ?SuggestionType $chosenType): ?WrittenIssue
    {
        $this->calls[] = [$text->value(), $chosenType];
        if (!$this->configured || null === $this->type) {
            return null;
        }

        return new WrittenIssue($chosenType ?? $this->type, $this->title, $this->answers);
    }
}
