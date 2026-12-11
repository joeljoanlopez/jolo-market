<?php

declare(strict_types=1);

namespace App\Tests\Unit\Suggestions\Domain;

use App\Suggestions\Domain\Issue\IssueDraft;
use App\Suggestions\Domain\Issue\TemplatedIssue;
use App\Suggestions\Domain\ValueObject\SuggestionText;
use App\Suggestions\Domain\ValueObject\SuggestionType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TemplatedIssueTest extends TestCase
{
    private const string TEXT = 'Cuando busco "café" no sale nada, pero con "cafe" sí.';

    #[Test]
    public function the_title_is_the_template_prefix_and_the_ai_title(): void
    {
        self::assertSame('[Bug]: La búsqueda ignora las tildes', $this->bug(title: 'La búsqueda ignora las tildes')->title());
        self::assertSame('[Feature]: Ver ofertas', TemplatedIssue::from(SuggestionType::Feature, 'Ver ofertas', [], $this->text())->title());
        self::assertSame('[Cambio]: Ordenar por precio', TemplatedIssue::from(SuggestionType::Change, 'Ordenar por precio', [], $this->text())->title());
    }

    #[Test]
    public function the_ai_title_is_one_line_cut_to_80_characters(): void
    {
        self::assertSame('[Bug]: '.str_repeat('á', 80), $this->bug(title: '  '.str_repeat('á', 81)."\n")->title());
        self::assertSame('[Bug]: Dos líneas', $this->bug(title: "Dos\nlíneas")->title());
    }

    #[Test]
    public function a_blank_ai_title_falls_back_to_the_start_of_the_text(): void
    {
        self::assertSame('[Bug]: Cuando busco "café" no sale nada, pero con "cafe" sí.', $this->bug(title: '  ')->title());
    }

    #[Test]
    public function the_body_has_every_field_in_order_then_the_original_text(): void
    {
        $issue = TemplatedIssue::from(SuggestionType::Change, 'Ordenar por precio', [
            'current' => 'Ordena por nombre.',
            'desired' => 'Ordenar por precio.',
            'reason' => '  ',
            'context' => null,
        ], $this->text());

        self::assertSame(
            "### Comportamiento actual\n\nOrdena por nombre.\n\n"
            ."### Comportamiento deseado\n\nOrdenar por precio.\n\n"
            ."### Motivo\n\n_No response_\n\n"
            ."### Decisiones afectadas\n\n_No response_\n\n"
            ."### Datos existentes y compatibilidad\n\n_No response_\n\n"
            ."### Criterios de aceptación\n\n_No response_\n\n"
            ."### Contexto adicional\n\n_No response_\n\n"
            ."### Texto original\n\n".self::TEXT,
            $issue->body(),
        );
    }

    #[Test]
    public function a_dropdown_keeps_an_answer_that_is_one_of_its_options(): void
    {
        $body = $this->bug(answers: ['area' => 'Búsqueda y comparación', 'frequency' => 'A veces', 'environment' => 'Desarrollo (local)'])->body();

        self::assertStringContainsString("### Zona de la aplicación\n\nBúsqueda y comparación\n\n", $body);
        self::assertStringContainsString("### ¿Con qué frecuencia pasa?\n\nA veces\n\n", $body);
        self::assertStringContainsString("### Entorno\n\nDesarrollo (local)\n\n", $body);
    }

    #[Test]
    public function a_dropdown_answer_outside_its_options_is_otra_for_the_area_produccion_for_the_environment_and_no_response_otherwise(): void
    {
        $body = $this->bug(answers: ['area' => 'El buscador', 'frequency' => 'Cada lunes', 'environment' => null])->body();

        self::assertStringContainsString("### Zona de la aplicación\n\nOtra\n\n", $body);
        self::assertStringContainsString("### ¿Con qué frecuencia pasa?\n\n_No response_\n\n", $body);
        self::assertStringContainsString("### Entorno\n\nProducción\n\n", $body);
    }

    #[Test]
    public function a_multiple_dropdown_keeps_the_answers_that_are_options_separated_by_commas(): void
    {
        $issue = TemplatedIssue::from(SuggestionType::Feature, 'Ofertas', ['roles' => ['Usuario (USER)', 'Cualquiera', 'Miembro de una lista']], $this->text());

        self::assertStringContainsString("### ¿Quién lo usa?\n\nUsuario (USER), Miembro de una lista\n\n", $issue->body());
    }

    #[Test]
    public function a_multiple_dropdown_without_a_valid_answer_has_no_response(): void
    {
        $issue = TemplatedIssue::from(SuggestionType::Feature, 'Ofertas', ['roles' => ['Cualquiera']], $this->text());

        self::assertStringContainsString("### ¿Quién lo usa?\n\n_No response_\n\n", $issue->body());
    }

    #[Test]
    public function a_field_rendered_as_code_is_a_code_block(): void
    {
        self::assertStringContainsString("### Logs\n\n```shell\nError 500\n```\n\n", $this->bug(answers: ['logs' => 'Error 500'])->body());
    }

    #[Test]
    public function answers_of_unknown_fields_are_left_out(): void
    {
        self::assertStringNotContainsString('maria', $this->bug(answers: ['author' => 'maria', 'problem' => 'maria'])->body());
    }

    #[Test]
    public function the_issue_has_the_template_labels(): void
    {
        self::assertSame(['bug'], $this->bug()->labels());
        self::assertSame(['enhancement'], TemplatedIssue::from(SuggestionType::Feature, 'Ofertas', [], $this->text())->labels());
    }

    /**
     * @param array<string, string|list<string>|null> $answers
     */
    private function bug(string $title = 'Tildes', array $answers = []): IssueDraft
    {
        return TemplatedIssue::from(SuggestionType::Bug, $title, $answers, $this->text());
    }

    private function text(): SuggestionText
    {
        return SuggestionText::fromString(self::TEXT);
    }
}
