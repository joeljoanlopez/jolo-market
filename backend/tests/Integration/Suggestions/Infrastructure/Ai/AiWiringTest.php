<?php

declare(strict_types=1);

namespace App\Tests\Integration\Suggestions\Infrastructure\Ai;

use App\Suggestions\Domain\ValueObject\SuggestionText;
use App\Suggestions\Infrastructure\Ai\OpenAiCompatibleIssueWriter;
use App\Suggestions\Infrastructure\Ai\OpenAiCompatibleTranscriber;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class AiWiringTest extends KernelTestCase
{
    #[Test]
    public function the_application_gets_the_openai_compatible_ais_which_are_not_configured_in_the_tests(): void
    {
        self::bootKernel();
        $writer = self::getContainer()->get('test.suggestions.issue_writer');
        $transcriber = self::getContainer()->get('test.suggestions.transcriber');

        self::assertInstanceOf(OpenAiCompatibleIssueWriter::class, $writer);
        self::assertNull($writer->write(SuggestionText::fromString('Quiero ver las ofertas'), null));
        self::assertInstanceOf(OpenAiCompatibleTranscriber::class, $transcriber);
        self::assertFalse($transcriber->isConfigured());
    }

    #[Test]
    public function the_issue_ai_may_take_300_seconds_and_the_transcription_120(): void
    {
        self::bootKernel();

        self::assertSame(['300', '120'], [$_SERVER['ISSUE_AI_TIMEOUT_SECONDS'] ?? null, $_SERVER['TRANSCRIPTION_AI_TIMEOUT_SECONDS'] ?? null]);
    }

    #[Test]
    public function the_first_retry_of_the_issue_ai_waits_60_seconds(): void
    {
        self::bootKernel();

        self::assertSame('60', $_SERVER['ISSUE_AI_RETRY_DELAY_SECONDS'] ?? null);
    }
}
