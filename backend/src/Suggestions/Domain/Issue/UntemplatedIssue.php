<?php

declare(strict_types=1);

namespace App\Suggestions\Domain\Issue;

use App\Suggestions\Domain\ValueObject\SuggestionText;
use App\Suggestions\Domain\ValueObject\SuggestionType;

/**
 * The issue opened without a template (PD-207, PD-214): the first 80 characters of the text as a
 * one-line title, the text alone as the body, and the chosen type's label or "suggestion".
 */
final class UntemplatedIssue
{
    public const string UNTYPED_LABEL = 'suggestion';
    public const int MAX_TITLE_LENGTH = 80;

    private function __construct()
    {
    }

    public static function from(SuggestionText $text, ?SuggestionType $type): IssueDraft
    {
        return new IssueDraft(
            self::title($text->value()),
            $text->value(),
            [$type?->label() ?? self::UNTYPED_LABEL],
        );
    }

    /**
     * One line, at most 80 characters, never cut inside a multibyte character.
     */
    public static function title(string $text): string
    {
        $oneLine = trim((string) preg_replace('/\s+/u', ' ', $text));

        return trim(mb_substr($oneLine, 0, self::MAX_TITLE_LENGTH));
    }
}
