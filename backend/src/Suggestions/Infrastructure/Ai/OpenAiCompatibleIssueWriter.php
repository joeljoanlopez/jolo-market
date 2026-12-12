<?php

declare(strict_types=1);

namespace App\Suggestions\Infrastructure\Ai;

use App\Suggestions\Application\IssueWriter;
use App\Suggestions\Application\WrittenIssue;
use App\Suggestions\Domain\Issue\FieldKind;
use App\Suggestions\Domain\Issue\IssueTemplates;
use App\Suggestions\Domain\Issue\TemplateField;
use App\Suggestions\Domain\Issue\UntemplatedIssue;
use App\Suggestions\Domain\ValueObject\SuggestionText;
use App\Suggestions\Domain\ValueObject\SuggestionType;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Asks a model on an OpenAI-compatible server to write a suggestion's issue as structured JSON
 * (PD-206, PD-210): its type, a title and an answer per field of that type's template. One attempt
 * at temperature 0 (the worker retries, PD-224); a technical failure or JSON that breaks the schema gives null (PD-207). Nothing
 * logged names the suggestion's text.
 */
final readonly class OpenAiCompatibleIssueWriter implements IssueWriter
{
    public const string PROMPT = <<<'PROMPT'
        You turn a user's suggestion about a web app that compares Spanish supermarket prices into a GitHub issue. Answer only with JSON that follows the given schema, written in Spanish.

        - type: "feature" when the app does not do it yet, "change" when it works as designed but should work differently, "bug" when it does not work as it should. When the user chose a type, use that one.
        - title: a short title of the issue, at most 80 characters, without a prefix such as "[Bug]:".
        - answers: one answer per field of the template of that type, using only what the suggestion says. Use null for the fields of the other types and for whatever the suggestion does not say. A dropdown answer is one of its options, copied exactly; "roles" is a list of them.
        - Never invent facts, and never mention who wrote the suggestion.
        PROMPT;

    public function __construct(
        private HttpClientInterface $http,
        private LoggerInterface $logger,
        private string $baseUrl,
        private string $model,
        private string $apiKey,
        private int $timeoutSeconds,
    ) {
    }

    public function isConfigured(): bool
    {
        return '' !== trim($this->baseUrl);
    }

    public function write(SuggestionText $text, ?SuggestionType $chosenType): ?WrittenIssue
    {
        if (!$this->isConfigured()) {
            return null;
        }
        $types = null === $chosenType ? SuggestionType::cases() : [$chosenType];

        try {
            $response = $this->http->request('POST', rtrim($this->baseUrl, '/').'/chat/completions', [
                'headers' => '' === $this->apiKey ? [] : ['Authorization' => 'Bearer '.$this->apiKey],
                'json' => $this->body($text, $chosenType, $types),
                'timeout' => $this->timeoutSeconds,
                'max_duration' => $this->timeoutSeconds,
            ]);
            $status = $response->getStatusCode();
            if ($status < 200 || $status >= 300) {
                return $this->failed('the server answered '.$status);
            }
            $answer = $response->getContent();
        } catch (ExceptionInterface $exception) {
            return $this->failed('the request failed: '.$exception::class);
        }

        $issue = self::content($answer);
        if (null === $issue) {
            return $this->failed('the answer has no JSON content');
        }

        return self::written($issue, $types) ?? $this->failed('the answer breaks the schema');
    }

    /**
     * @param list<SuggestionType> $types
     *
     * @return array<string, mixed>
     */
    private function body(SuggestionText $text, ?SuggestionType $chosenType, array $types): array
    {
        $templates = [];
        foreach ($types as $type) {
            $templates[$type->value] = array_map(static fn (TemplateField $field): array => array_filter([
                'id' => $field->id,
                'label' => $field->label,
                'kind' => $field->kind->value,
                'options' => [] === $field->options ? null : $field->options,
                'multiple' => $field->multiple ?: null,
            ], static fn (mixed $value): bool => null !== $value), IssueTemplates::fieldsOf($type));
        }

        return [
            'model' => $this->model,
            'stream' => false,
            'temperature' => 0,
            'messages' => [
                ['role' => 'system', 'content' => self::PROMPT],
                ['role' => 'user', 'content' => 'Chosen type: '.($chosenType->value ?? 'none')."\n\n"
                    .'Templates: '.json_encode($templates, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR)."\n\n"
                    ."Suggestion:\n".$text->value()],
            ],
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => ['name' => 'issue', 'strict' => true, 'schema' => self::schema($types)],
            ],
        ];
    }

    /**
     * @param list<SuggestionType> $types
     *
     * @return array<string, mixed>
     */
    private static function schema(array $types): array
    {
        $answers = [];
        foreach (self::fields($types) as $field) {
            $answers[$field->id] = self::answerSchema($field);
        }

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['type', 'title', 'answers'],
            'properties' => [
                'type' => ['type' => 'string', 'enum' => array_map(static fn (SuggestionType $type): string => $type->value, $types)],
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => UntemplatedIssue::MAX_TITLE_LENGTH],
                'answers' => ['type' => 'object', 'additionalProperties' => false, 'required' => array_keys($answers), 'properties' => $answers],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function answerSchema(TemplateField $field): array
    {
        if (FieldKind::Dropdown !== $field->kind) {
            return ['type' => ['string', 'null']];
        }
        if ($field->multiple) {
            return ['type' => 'array', 'items' => ['type' => 'string', 'enum' => $field->options]];
        }

        return ['type' => ['string', 'null'], 'enum' => [...$field->options, null]];
    }

    /**
     * Every field of the given types once, in template order; a field id shared by several
     * templates (acceptance, context) keeps its first description.
     *
     * @param list<SuggestionType> $types
     *
     * @return array<string, TemplateField>
     */
    private static function fields(array $types): array
    {
        $fields = [];
        foreach ($types as $type) {
            foreach (IssueTemplates::fieldsOf($type) as $field) {
                $fields[$field->id] ??= $field;
            }
        }

        return $fields;
    }

    /**
     * @return array<mixed>|null
     */
    private static function content(string $answer): ?array
    {
        $content = json_decode($answer, true);
        foreach (['choices', 0, 'message', 'content'] as $key) {
            $content = \is_array($content) ? ($content[$key] ?? null) : null;
        }
        if (!\is_string($content)) {
            return null;
        }
        $issue = json_decode($content, true);

        return \is_array($issue) ? $issue : null;
    }

    /**
     * Dropdown answers outside their options are not rejected here: TemplatedIssue replaces them (PD-210).
     *
     * @param array<mixed>         $issue
     * @param list<SuggestionType> $types
     */
    private static function written(array $issue, array $types): ?WrittenIssue
    {
        $keys = array_keys($issue);
        sort($keys);
        if (['answers', 'title', 'type'] !== $keys || !\is_string($issue['type']) || !\is_string($issue['title']) || '' === trim($issue['title']) || !\is_array($issue['answers'])) {
            return null;
        }
        $type = SuggestionType::tryFrom($issue['type']);
        if (null === $type || !\in_array($type, $types, true)) {
            return null;
        }

        $known = self::fields($types);
        $answers = [];
        foreach ($issue['answers'] as $id => $answer) {
            if (!\is_string($id) || !isset($known[$id])) {
                return null;
            }
            $valid = match (true) {
                null === $answer, \is_string($answer) => $answer,
                \is_array($answer) => self::options($answer),
                default => false,
            };
            if (false === $valid) {
                return null;
            }
            $answers[$id] = $valid;
        }

        return new WrittenIssue($type, $issue['title'], $answers);
    }

    /**
     * @param array<mixed> $answer
     *
     * @return list<string>|false false when it is not a list of strings
     */
    private static function options(array $answer): array|false
    {
        if (!array_is_list($answer)) {
            return false;
        }
        $options = [];
        foreach ($answer as $option) {
            if (!\is_string($option)) {
                return false;
            }
            $options[] = $option;
        }

        return $options;
    }

    private function failed(string $reason): null
    {
        $this->logger->warning('Suggestion issue not written by the AI: {reason}.', ['reason' => $reason]);

        return null;
    }
}
