<?php

declare(strict_types=1);

namespace App\Suggestions\Application\Availability;

use App\Suggestions\Application\IssueTracker;
use App\Suggestions\Application\Transcriber;

/**
 * What the SPA shows (PD-205, PD-207): suggestions need GitHub, voice notes need GitHub and the
 * transcription AI.
 */
final readonly class GetSuggestionsAvailabilityHandler
{
    public function __construct(private IssueTracker $tracker, private Transcriber $transcriber)
    {
    }

    public function __invoke(): SuggestionsAvailability
    {
        $suggestions = $this->tracker->isConfigured();

        return new SuggestionsAvailability($suggestions, $suggestions && $this->transcriber->isConfigured());
    }
}
