<?php

declare(strict_types=1);

namespace App\Suggestions\Application;

use App\Suggestions\Domain\ValueObject\SuggestionText;
use App\Suggestions\Domain\ValueObject\SuggestionType;

/**
 * Port to the issue AI (PD-206, PD-210): from the text, and the type when the user chose one, it
 * decides the type and writes a title and an answer per field of that type's template.
 */
interface IssueWriter
{
    /**
     * False when ISSUE_AI_BASE_URL is empty: issues stay plain and there is no rewrite status (PD-207, PD-227).
     */
    public function isConfigured(): bool;

    /**
     * @return WrittenIssue|null null when the AI is not configured or fails (PD-207); one attempt, the worker retries (PD-224)
     */
    public function write(SuggestionText $text, ?SuggestionType $chosenType): ?WrittenIssue;
}
