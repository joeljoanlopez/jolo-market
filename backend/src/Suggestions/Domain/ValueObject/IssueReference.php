<?php

declare(strict_types=1);

namespace App\Suggestions\Domain\ValueObject;

/**
 * The GitHub issue a suggestion opened (PD-204): its number, its web URL and its current title.
 */
final readonly class IssueReference
{
    private function __construct(private int $number, private string $url, private string $title)
    {
    }

    public static function of(int $number, string $url, string $title): self
    {
        if ($number < 1) {
            throw InvalidIssueReference::number();
        }
        if (!str_starts_with($url, 'https://')) {
            throw InvalidIssueReference::url();
        }
        if ('' === trim($title)) {
            throw InvalidIssueReference::title();
        }

        return new self($number, $url, $title);
    }

    public function withTitle(string $title): self
    {
        return self::of($this->number, $this->url, $title);
    }

    public function number(): int
    {
        return $this->number;
    }

    public function url(): string
    {
        return $this->url;
    }

    public function title(): string
    {
        return $this->title;
    }
}
