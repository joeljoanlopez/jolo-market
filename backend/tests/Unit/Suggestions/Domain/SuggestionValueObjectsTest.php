<?php

declare(strict_types=1);

namespace App\Tests\Unit\Suggestions\Domain;

use App\Suggestions\Domain\ValueObject\InvalidIssueReference;
use App\Suggestions\Domain\ValueObject\InvalidSuggestionText;
use App\Suggestions\Domain\ValueObject\IssueReference;
use App\Suggestions\Domain\ValueObject\SuggestionText;
use App\Suggestions\Domain\ValueObject\SuggestionType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SuggestionValueObjectsTest extends TestCase
{
    #[Test]
    public function a_suggestion_text_is_trimmed(): void
    {
        self::assertSame('Quiero ver ofertas', SuggestionText::fromString("  Quiero ver ofertas \n")->value());
    }

    #[Test]
    public function a_suggestion_text_accepts_10_and_5000_characters(): void
    {
        self::assertSame(10, mb_strlen(SuggestionText::fromString(str_repeat('é', 10))->value()));
        self::assertSame(5000, mb_strlen(SuggestionText::fromString(str_repeat('é', 5000))->value()));
    }

    #[Test]
    #[DataProvider('invalidTexts')]
    public function a_suggestion_text_has_10_to_5000_characters_after_trimming(string $text): void
    {
        $this->expectException(InvalidSuggestionText::class);

        SuggestionText::fromString($text);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidTexts(): iterable
    {
        yield 'empty' => [''];
        yield 'nine characters once trimmed' => ['   123456789   '];
        yield '5001 characters' => [str_repeat('a', 5001)];
    }

    #[Test]
    public function each_type_has_its_template_title_prefix_and_label(): void
    {
        self::assertSame(['feature.yml', '[Feature]: ', 'enhancement'], [SuggestionType::Feature->templateFile(), SuggestionType::Feature->titlePrefix(), SuggestionType::Feature->label()]);
        self::assertSame(['change.yml', '[Cambio]: ', 'change'], [SuggestionType::Change->templateFile(), SuggestionType::Change->titlePrefix(), SuggestionType::Change->label()]);
        self::assertSame(['bug.yml', '[Bug]: ', 'bug'], [SuggestionType::Bug->templateFile(), SuggestionType::Bug->titlePrefix(), SuggestionType::Bug->label()]);
    }

    #[Test]
    public function a_type_is_found_by_its_label(): void
    {
        self::assertSame(SuggestionType::Feature, SuggestionType::fromLabel('enhancement'));
        self::assertSame(SuggestionType::Bug, SuggestionType::fromLabel('bug'));
        self::assertNull(SuggestionType::fromLabel('suggestion'));
    }

    #[Test]
    public function an_issue_reference_keeps_its_number_url_and_title(): void
    {
        $issue = IssueReference::of(112, 'https://github.com/acme/market/issues/112', 'Ver ofertas');

        self::assertSame([112, 'https://github.com/acme/market/issues/112', 'Ver ofertas'], [$issue->number(), $issue->url(), $issue->title()]);
    }

    #[Test]
    public function an_issue_reference_with_a_new_title_keeps_its_number_and_url(): void
    {
        $issue = IssueReference::of(112, 'https://github.com/acme/market/issues/112', 'Ver ofertas')->withTitle('[Feature]: Ofertas');

        self::assertSame([112, 'https://github.com/acme/market/issues/112', '[Feature]: Ofertas'], [$issue->number(), $issue->url(), $issue->title()]);
    }

    #[Test]
    #[DataProvider('invalidIssues')]
    public function an_issue_reference_needs_a_positive_number_an_https_url_and_a_title(int $number, string $url, string $title): void
    {
        $this->expectException(InvalidIssueReference::class);

        IssueReference::of($number, $url, $title);
    }

    /**
     * @return iterable<string, array{int, string, string}>
     */
    public static function invalidIssues(): iterable
    {
        yield 'zero' => [0, 'https://github.com/acme/market/issues/1', 'Título'];
        yield 'not https' => [1, 'http://github.com/acme/market/issues/1', 'Título'];
        yield 'empty title' => [1, 'https://github.com/acme/market/issues/1', ' '];
    }
}
