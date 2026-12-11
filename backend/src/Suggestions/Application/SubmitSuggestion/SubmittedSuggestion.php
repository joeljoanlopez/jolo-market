<?php

declare(strict_types=1);

namespace App\Suggestions\Application\SubmitSuggestion;

final readonly class SubmittedSuggestion
{
    public function __construct(public string $id, public string $issueUrl)
    {
    }
}
