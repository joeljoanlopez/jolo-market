<?php

declare(strict_types=1);

namespace App\Tests\Unit\Suggestions\Application;

use App\Suggestions\Application\Availability\GetSuggestionsAvailabilityHandler;
use App\Tests\Support\Suggestions\InMemoryIssueTracker;
use App\Tests\Support\Suggestions\InMemoryTranscriber;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class GetSuggestionsAvailabilityHandlerTest extends TestCase
{
    #[Test]
    public function suggestions_and_voice_notes_are_enabled_when_github_and_transcription_are_configured(): void
    {
        $availability = (new GetSuggestionsAvailabilityHandler(new InMemoryIssueTracker(), new InMemoryTranscriber()))();

        self::assertTrue($availability->suggestionsEnabled);
        self::assertTrue($availability->voiceNotesEnabled);
    }

    #[Test]
    public function voice_notes_are_disabled_without_transcription(): void
    {
        $availability = (new GetSuggestionsAvailabilityHandler(new InMemoryIssueTracker(), InMemoryTranscriber::notConfigured()))();

        self::assertTrue($availability->suggestionsEnabled);
        self::assertFalse($availability->voiceNotesEnabled);
    }

    #[Test]
    public function everything_is_disabled_without_github(): void
    {
        $availability = (new GetSuggestionsAvailabilityHandler(InMemoryIssueTracker::notConfigured(), new InMemoryTranscriber()))();

        self::assertFalse($availability->suggestionsEnabled);
        self::assertFalse($availability->voiceNotesEnabled);
    }
}
