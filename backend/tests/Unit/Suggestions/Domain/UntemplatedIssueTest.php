<?php

declare(strict_types=1);

namespace App\Tests\Unit\Suggestions\Domain;

use App\Suggestions\Domain\Issue\UntemplatedIssue;
use App\Suggestions\Domain\ValueObject\SuggestionText;
use App\Suggestions\Domain\ValueObject\SuggestionType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class UntemplatedIssueTest extends TestCase
{
    #[Test]
    public function a_short_text_is_the_whole_title_and_the_body(): void
    {
        $issue = UntemplatedIssue::from(SuggestionText::fromString('  Quiero ver las ofertas  '), SuggestionType::Feature);

        self::assertSame('Quiero ver las ofertas', $issue->title());
        self::assertSame('Quiero ver las ofertas', $issue->body());
    }

    #[Test]
    public function the_title_is_the_first_80_characters_cut_on_a_character_boundary(): void
    {
        $text = str_repeat('ñ', 79).'éxito y algo más';

        $issue = UntemplatedIssue::from(SuggestionText::fromString($text), null);

        self::assertSame(str_repeat('ñ', 79).'é', $issue->title());
        self::assertSame($text, $issue->body());
    }

    #[Test]
    public function the_title_is_one_line(): void
    {
        $issue = UntemplatedIssue::from(SuggestionText::fromString("Primera línea\n\n  segunda\tlínea"), null);

        self::assertSame('Primera línea segunda línea', $issue->title());
        self::assertSame("Primera línea\n\n  segunda\tlínea", $issue->body());
    }

    #[Test]
    public function the_label_is_the_chosen_type_s(): void
    {
        self::assertSame(['change'], UntemplatedIssue::from(SuggestionText::fromString('Cambiad el orden'), SuggestionType::Change)->labels());
    }

    #[Test]
    public function the_label_is_suggestion_without_a_type(): void
    {
        self::assertSame(['suggestion'], UntemplatedIssue::from(SuggestionText::fromString('Cambiad el orden'), null)->labels());
    }
}
