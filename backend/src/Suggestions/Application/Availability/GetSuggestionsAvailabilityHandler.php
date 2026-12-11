<?php

declare(strict_types=1);

namespace App\Suggestions\Application\Availability;

use App\Suggestions\Application\IssueTracker;
use App\Suggestions\Application\IssueWriter;
use App\Suggestions\Application\Transcriber;

/**
 * What the SPA shows (PD-205, PD-207, PD-227): suggestions need GitHub, voice notes need GitHub and the
 * transcription AI, and the rewrite status with "Reintentar" needs GitHub and the issue AI.
 */
final readonly class GetSuggestionsAvailabilityHandler
{
    public function __construct(private IssueTracker $tracker, private Transcriber $transcriber, private IssueWriter $writer)
    {
    }

    public function __invoke(): SuggestionsAvailability
    {
        $suggestions = $this->tracker->isConfigured();

        return new SuggestionsAvailability(
            $suggestions,
            $suggestions && $this->transcriber->isConfigured(),
            $suggestions && $this->writer->isConfigured(),
        );
    }
}
