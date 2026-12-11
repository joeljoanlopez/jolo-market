<?php

declare(strict_types=1);

namespace App\Tests\Unit\Suggestions\Application;

use App\Suggestions\Application\Availability\GetSuggestionsAvailabilityHandler;
use App\Tests\Support\Suggestions\InMemoryIssueTracker;
use App\Tests\Support\Suggestions\InMemoryIssueWriter;
use App\Tests\Support\Suggestions\InMemoryTranscriber;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class GetSuggestionsAvailabilityHandlerTest extends TestCase
{
    #[Test]
    public function suggestions_and_voice_notes_are_enabled_when_github_and_transcription_are_configured(): void
    {
        $availability = (new GetSuggestionsAvailabilityHandler(new InMemoryIssueTracker(), new InMemoryTranscriber(), InMemoryIssueWriter::failing()))();

        self::assertTrue($availability->suggestionsEnabled);
        self::assertTrue($availability->voiceNotesEnabled);
    }

    #[Test]
    public function voice_notes_are_disabled_without_transcription(): void
    {
        $availability = (new GetSuggestionsAvailabilityHandler(new InMemoryIssueTracker(), InMemoryTranscriber::notConfigured(), InMemoryIssueWriter::failing()))();

        self::assertTrue($availability->suggestionsEnabled);
        self::assertFalse($availability->voiceNotesEnabled);
    }

    #[Test]
    public function everything_is_disabled_without_github(): void
    {
        $availability = (new GetSuggestionsAvailabilityHandler(InMemoryIssueTracker::notConfigured(), new InMemoryTranscriber(), InMemoryIssueWriter::failing()))();

        self::assertFalse($availability->suggestionsEnabled);
        self::assertFalse($availability->voiceNotesEnabled);
    }

    #[Test]
    public function the_issue_rewrite_is_enabled_with_github_and_the_issue_ai(): void
    {
        self::assertTrue((new GetSuggestionsAvailabilityHandler(new InMemoryIssueTracker(), new InMemoryTranscriber(), InMemoryIssueWriter::failing()))()->issueRewriteEnabled);
    }

    #[Test]
    public function the_issue_rewrite_is_disabled_without_the_issue_ai(): void
    {
        self::assertFalse((new GetSuggestionsAvailabilityHandler(new InMemoryIssueTracker(), new InMemoryTranscriber(), InMemoryIssueWriter::notConfigured()))()->issueRewriteEnabled);
    }

    #[Test]
    public function the_issue_rewrite_is_disabled_without_github(): void
    {
        self::assertFalse((new GetSuggestionsAvailabilityHandler(InMemoryIssueTracker::notConfigured(), new InMemoryTranscriber(), InMemoryIssueWriter::failing()))()->issueRewriteEnabled);
    }
}
