<?php

declare(strict_types=1);

namespace App\Suggestions\Domain\ValueObject;

/**
 * What a user suggests (PD-209): 10 to 5000 characters after trimming.
 */
final readonly class SuggestionText
{
    public const int MIN_LENGTH = 10;
    public const int MAX_LENGTH = 5000;

    private function __construct(private string $value)
    {
    }

    public static function fromString(string $value): self
    {
        $trimmed = trim($value);
        $length = mb_strlen($trimmed);
        if ($length < self::MIN_LENGTH || $length > self::MAX_LENGTH) {
            throw InvalidSuggestionText::length(self::MIN_LENGTH, self::MAX_LENGTH);
        }

        return new self($trimmed);
    }

    public function value(): string
    {
        return $this->value;
    }
}
