<?php

declare(strict_types=1);

namespace App\Suggestions\Application\SubmitSuggestion;

final readonly class SubmitSuggestionCommand
{
    /**
     * @param string|null $type feature, change, bug, or null to let the issue AI decide
     */
    public function __construct(public string $actorId, public string $text, public ?string $type)
    {
    }
}
