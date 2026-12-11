<?php

declare(strict_types=1);

namespace App\Tests\Unit\Suggestions\Application;

use App\Suggestions\Domain\ValueObject\SuggestionType;
use App\Tests\Support\Suggestions\InMemoryIssueWriter;
use PHPUnit\Framework\Attributes\Test;

final class RewriteSuggestionIssueHandlerTest extends SuggestionHandlersTestCase
{
    #[Test]
    public function the_ai_rewrites_the_issue_from_the_template_of_its_type(): void
    {
        $id = $this->submit('Cuando busco café no sale nada', null)->id;

        $this->rewrite($id, new InMemoryIssueWriter(SuggestionType::Bug, 'La búsqueda ignora las tildes', ['actual' => 'No sale nada.']));

        $draft = $this->tracker->draft(100);
        self::assertSame('[Bug]: La búsqueda ignora las tildes', $draft->title());
        self::assertStringStartsWith("### Qué pasa\n\nNo sale nada.\n\n", $draft->body());
        self::assertStringEndsWith("### Texto original\n\nCuando busco café no sale nada", $draft->body());
        self::assertSame(['bug'], $draft->labels());
    }

    #[Test]
    public function a_suggestion_without_a_type_takes_the_ai_s_and_the_new_title(): void
    {
        $id = $this->submit('Cuando busco café no sale nada', null)->id;

        $this->rewrite($id, new InMemoryIssueWriter(SuggestionType::Bug, 'Tildes'));

        self::assertSame(SuggestionType::Bug, $this->suggestion($id)->type());
        self::assertSame('[Bug]: Tildes', $this->suggestion($id)->issue()->title());
    }

    #[Test]
    public function the_chosen_type_is_passed_to_the_ai_and_kept(): void
    {
        $id = $this->submit('Ordenad la lista por precio, por favor', 'change')->id;
        $writer = new InMemoryIssueWriter(SuggestionType::Feature, 'Ordenar por precio');

        $this->rewrite($id, $writer);

        self::assertSame([['Ordenad la lista por precio, por favor', SuggestionType::Change]], $writer->calls);
        self::assertSame(SuggestionType::Change, $this->suggestion($id)->type());
        self::assertSame('[Cambio]: Ordenar por precio', $this->tracker->draft(100)->title());
    }

    #[Test]
    public function when_the_ai_is_missing_or_fails_the_issue_and_the_suggestion_stay_plain(): void
    {
        $id = $this->submit('Cuando busco café no sale nada', null)->id;
        $before = $this->tracker->draft(100);

        $this->rewrite($id, InMemoryIssueWriter::failing());

        self::assertSame($before, $this->tracker->draft(100));
        self::assertNull($this->suggestion($id)->type());
        self::assertSame('Cuando busco café no sale nada', $this->suggestion($id)->issue()->title());
    }

    #[Test]
    public function when_the_edit_fails_the_suggestion_stays_plain(): void
    {
        $id = $this->submit('Cuando busco café no sale nada', null)->id;
        $this->tracker->failFromNowOn();

        $this->rewrite($id, new InMemoryIssueWriter(SuggestionType::Bug, 'Tildes'));

        self::assertNull($this->suggestion($id)->type());
        self::assertSame('Cuando busco café no sale nada', $this->suggestion($id)->issue()->title());
    }

    #[Test]
    public function an_unknown_suggestion_is_ignored(): void
    {
        $writer = new InMemoryIssueWriter(SuggestionType::Bug, 'Tildes');

        $this->rewrite('0193ffff-0000-7000-8000-000000000099', $writer);

        self::assertSame([], $writer->calls);
    }
}
