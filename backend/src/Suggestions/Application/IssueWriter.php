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
     * @return WrittenIssue|null null when the AI is not configured or fails (PD-207); one attempt
     */
    public function write(SuggestionText $text, ?SuggestionType $chosenType): ?WrittenIssue;
}
