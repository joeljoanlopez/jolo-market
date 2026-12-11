<?php

declare(strict_types=1);

namespace App\Suggestions\Domain\Issue;

/**
 * The title, body and labels of an issue about to be opened or rewritten.
 */
final readonly class IssueDraft
{
    /**
     * @param list<string> $labels
     */
    public function __construct(private string $title, private string $body, private array $labels)
    {
    }

    public function title(): string
    {
        return $this->title;
    }

    public function body(): string
    {
        return $this->body;
    }

    /**
     * @return list<string>
     */
    public function labels(): array
    {
        return $this->labels;
    }
}
