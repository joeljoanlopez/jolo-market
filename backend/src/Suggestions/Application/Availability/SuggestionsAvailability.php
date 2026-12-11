<?php

declare(strict_types=1);

namespace App\Suggestions\Application\Availability;

final readonly class SuggestionsAvailability
{
    public function __construct(public bool $suggestionsEnabled, public bool $voiceNotesEnabled, public bool $issueRewriteEnabled)
    {
    }
}
