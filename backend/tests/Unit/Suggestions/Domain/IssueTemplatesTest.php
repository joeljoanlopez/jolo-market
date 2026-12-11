<?php

declare(strict_types=1);

namespace App\Tests\Unit\Suggestions\Domain;

use App\Suggestions\Domain\Issue\IssueTemplates;
use App\Suggestions\Domain\Issue\TemplateField;
use App\Suggestions\Domain\ValueObject\SuggestionType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * IssueTemplates mirrors .github/ISSUE_TEMPLATE/*.yml (PD-210). This test fails when they stop matching.
 * compose.yaml mounts that folder next to backend/ in the php container.
 */
final class IssueTemplatesTest extends TestCase
{
    #[Test]
    #[DataProvider('types')]
    public function the_fields_mirror_the_repository_template(SuggestionType $type): void
    {
        $template = Yaml::parseFile(\dirname(__DIR__, 5).'/.github/ISSUE_TEMPLATE/'.$type->templateFile());
        self::assertIsArray($template);

        self::assertSame(self::fieldsOfYaml($template), array_map(self::described(...), IssueTemplates::fieldsOf($type)));
        self::assertSame($type->titlePrefix(), $template['title'] ?? null);
        self::assertSame([$type->label()], $template['labels'] ?? null);
    }

    /**
     * @return iterable<string, array{SuggestionType}>
     */
    public static function types(): iterable
    {
        foreach (SuggestionType::cases() as $type) {
            yield $type->value => [$type];
        }
    }

    /**
     * @param array<mixed> $template
     *
     * @return list<array<string, mixed>>
     */
    private static function fieldsOfYaml(array $template): array
    {
        self::assertIsArray($template['body'] ?? null);
        $fields = [];
        foreach ($template['body'] as $item) {
            self::assertIsArray($item);
            if ('markdown' === $item['type']) {
                continue;
            }
            self::assertIsArray($item['attributes']);
            $fields[] = [
                'id' => $item['id'],
                'label' => $item['attributes']['label'],
                'kind' => $item['type'],
                'options' => $item['attributes']['options'] ?? [],
                'multiple' => $item['attributes']['multiple'] ?? false,
                'render' => $item['attributes']['render'] ?? null,
            ];
        }

        return $fields;
    }

    /**
     * @return array<string, mixed>
     */
    private static function described(TemplateField $field): array
    {
        return [
            'id' => $field->id,
            'label' => $field->label,
            'kind' => $field->kind->value,
            'options' => $field->options,
            'multiple' => $field->multiple,
            'render' => $field->render,
        ];
    }
}
