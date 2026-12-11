<?php

declare(strict_types=1);

namespace App\Tests\Integration\Suggestions\Infrastructure\Messenger;

use App\Suggestions\Application\RewriteIssue\RewriteSuggestionIssueCommand;
use App\Suggestions\Application\SuggestionIssueQueue;
use App\Suggestions\Domain\ValueObject\SuggestionId;
use App\Suggestions\Infrastructure\Messenger\RewriteSuggestionIssueMessageHandler;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class MessengerSuggestionIssueQueueTest extends KernelTestCase
{
    private const string SUGGESTION = '0193dddd-0000-7000-8000-000000000001';

    #[Test]
    public function a_rewrite_is_queued_on_the_suggestions_transport_for_the_worker(): void
    {
        self::bootKernel();
        $queue = self::getContainer()->get('test.suggestions.issue_queue');
        self::assertInstanceOf(SuggestionIssueQueue::class, $queue);

        $queue->requestRewrite(SuggestionId::fromString(self::SUGGESTION));

        $transport = self::getContainer()->get('messenger.transport.suggestions');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        $sent = $transport->getSent();
        self::assertCount(1, $sent);
        $message = $sent[0]->getMessage();
        self::assertInstanceOf(RewriteSuggestionIssueCommand::class, $message);
        self::assertSame(self::SUGGESTION, $message->suggestionId);
    }

    #[Test]
    public function the_worker_runs_the_rewrite(): void
    {
        self::bootKernel();
        $handler = self::getContainer()->get(RewriteSuggestionIssueMessageHandler::class);
        self::assertInstanceOf(RewriteSuggestionIssueMessageHandler::class, $handler);

        // Unknown suggestion and GitHub not configured in the tests: it does nothing, and does not fail.
        $handler(new RewriteSuggestionIssueCommand(self::SUGGESTION));

        $this->addToAssertionCount(1);
    }
}
