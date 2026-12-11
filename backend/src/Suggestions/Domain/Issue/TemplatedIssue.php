<?php

declare(strict_types=1);

namespace App\Suggestions\Domain\Issue;

use App\Suggestions\Domain\ValueObject\SuggestionText;
use App\Suggestions\Domain\ValueObject\SuggestionType;

/**
 * The issue the issue AI writes from a type's template (PD-210): the template's title prefix and the
 * AI's title, every field of the template as GitHub renders an issue form, the user's text unchanged
 * under "Texto original", and the template's labels. Only the AI's answers to the template's fields
 * are used, so nothing else (such as the author, PD-204) can reach the issue.
 */
final class TemplatedIssue
{
    public const string NO_RESPONSE = '_No response_';
    public const string ORIGINAL_TEXT_LABEL = 'Texto original';

    private function __construct()
    {
    }

    /**
     * @param array<string, string|list<string>|null> $answers by field id
     */
    public static function from(SuggestionType $type, string $title, array $answers, SuggestionText $text): IssueDraft
    {
        $sections = [];
        foreach (IssueTemplates::fieldsOf($type) as $field) {
            $sections[] = self::section($field->label, self::answer($field, $answers[$field->id] ?? null));
        }
        $sections[] = self::section(self::ORIGINAL_TEXT_LABEL, $text->value());

        return new IssueDraft(self::title($type, $title, $text), implode("\n\n", $sections), [$type->label()]);
    }

    private static function title(SuggestionType $type, string $title, SuggestionText $text): string
    {
        $oneLine = UntemplatedIssue::title($title);

        return $type->titlePrefix().('' === $oneLine ? UntemplatedIssue::title($text->value()) : $oneLine);
    }

    private static function section(string $label, string $content): string
    {
        return '### '.$label."\n\n".$content;
    }

    /**
     * @param string|list<string>|null $answer
     */
    private static function answer(TemplateField $field, string|array|null $answer): string
    {
        if (FieldKind::Dropdown === $field->kind) {
            return self::choice($field, $answer);
        }
        $written = \is_string($answer) ? trim($answer) : '';
        if ('' === $written) {
            return self::NO_RESPONSE;
        }

        return null === $field->render ? $written : '```'.$field->render."\n".$written."\n```";
    }

    /**
     * @param string|list<string>|null $answer
     */
    private static function choice(TemplateField $field, string|array|null $answer): string
    {
        $answers = \is_array($answer) ? $answer : (null === $answer ? [] : [$answer]);
        $chosen = array_values(array_unique(array_filter(
            array_map(trim(...), $answers),
            static fn (string $option): bool => \in_array($option, $field->options, true),
        )));
        if (!$field->multiple) {
            $chosen = \array_slice($chosen, 0, 1);
        }

        return [] === $chosen ? ($field->fallback ?? self::NO_RESPONSE) : implode(', ', $chosen);
    }
}
