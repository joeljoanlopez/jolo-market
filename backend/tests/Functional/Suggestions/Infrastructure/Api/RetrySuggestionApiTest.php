<?php

declare(strict_types=1);

namespace App\Tests\Functional\Suggestions\Infrastructure\Api;

use App\Shared\Infrastructure\Persistence\Dbal\BinaryUuid;
use App\Suggestions\Application\RewriteIssue\RewriteSuggestionIssueCommand;
use App\Suggestions\Infrastructure\Messenger\MessengerSuggestionIssueQueue;
use App\Tests\Support\Suggestions\InMemoryIssueWriter;
use App\Tests\Support\Suggestions\InMemorySuggestionIssueQueue;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * E27.7: POST /api/suggestions/{id}/retry (PD-226, PD-227, PD-230, PD-231).
 */
final class RetrySuggestionApiTest extends SuggestionsApiTestCase
{
    private const string UNKNOWN = '0193ffff-0000-7000-8000-000000000099';

    #[Test]
    public function the_author_retries_a_failed_suggestion_which_is_rewriting_again(): void
    {
        $this->start();
        $id = $this->failedSuggestion();

        $this->send('POST', '/api/suggestions/'.$id.'/retry');

        self::assertResponseStatusCodeSame(202);
        $sent = $this->transport()->getSent();
        self::assertCount(1, $sent);
        $message = $sent[0]->getMessage();
        self::assertInstanceOf(RewriteSuggestionIssueCommand::class, $message);
        self::assertSame($id, $message->suggestionId);
        $this->send('GET', '/api/suggestions');
        self::assertSame('rewriting', $this->firstRewriteStatus());
    }

    #[Test]
    public function an_admin_retries_anyone_s_suggestion(): void
    {
        $this->start();
        $id = $this->failedSuggestion();
        $this->actAs('admin');

        $this->send('POST', '/api/suggestions/'.$id.'/retry');

        self::assertResponseStatusCodeSame(202);
    }

    #[Test]
    public function anyone_else_an_unknown_or_a_malformed_id_is_404(): void
    {
        $this->start();
        $id = $this->failedSuggestion();
        $this->actAs('joan');

        $this->send('POST', '/api/suggestions/'.$id.'/retry');
        $this->assertProblem(404);
        $this->send('POST', '/api/suggestions/'.self::UNKNOWN.'/retry');
        $this->assertProblem(404);
        $this->send('POST', '/api/suggestions/not-a-uuid/retry');
        $this->assertProblem(404);
    }

    #[Test]
    public function without_the_issue_ai_it_is_404(): void
    {
        $this->start(writer: InMemoryIssueWriter::notConfigured());
        $id = $this->failedSuggestion();

        $this->send('POST', '/api/suggestions/'.$id.'/retry');

        $this->assertProblem(404);
    }

    #[Test]
    public function a_rewriting_suggestion_is_409(): void
    {
        $this->start();
        $this->send('POST', '/api/suggestions', ['text' => 'Quiero ver las ofertas de la semana']);
        $id = $this->json()['id'] ?? null;
        self::assertIsString($id);

        $this->send('POST', '/api/suggestions/'.$id.'/retry');

        $this->assertProblem(409);
    }

    #[Test]
    public function a_suggestion_whose_issue_is_closed_is_409(): void
    {
        $this->start();
        $id = $this->failedSuggestion();
        $this->tracker->close(100);

        $this->send('POST', '/api/suggestions/'.$id.'/retry');

        $this->assertProblem(409);
    }

    #[Test]
    public function github_failing_is_502(): void
    {
        $this->start();
        $id = $this->failedSuggestion();
        $this->tracker->failFromNowOn();

        $this->send('POST', '/api/suggestions/'.$id.'/retry');

        $this->assertProblem(502);
    }

    #[Test]
    public function a_retry_that_cannot_be_queued_is_502_and_the_suggestion_stays_failed(): void
    {
        $this->start();
        $queue = new InMemorySuggestionIssueQueue();
        self::getContainer()->set(MessengerSuggestionIssueQueue::class, $queue);
        $id = $this->failedSuggestion();
        $queue->failFromNowOn();

        $this->send('POST', '/api/suggestions/'.$id.'/retry');

        $this->assertProblem(502);
        $this->send('GET', '/api/suggestions');
        self::assertSame('failed', $this->firstRewriteStatus());
    }

    /**
     * Maria sends a suggestion (issue 100, open) whose rewrite failed.
     */
    private function failedSuggestion(): string
    {
        $this->send('POST', '/api/suggestions', ['text' => 'Quiero ver las ofertas de la semana']);
        $id = $this->json()['id'] ?? null;
        self::assertIsString($id);
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement("UPDATE suggestion SET rewrite_status = 'failed' WHERE id = ?", [BinaryUuid::toDatabase($id)], [ParameterType::BINARY]);

        return $id;
    }

    private function firstRewriteStatus(): mixed
    {
        $items = $this->json()['items'] ?? null;
        self::assertIsArray($items);
        self::assertIsArray($items[0] ?? null);

        return $items[0]['rewriteStatus'] ?? null;
    }

    private function transport(): InMemoryTransport
    {
        $transport = self::getContainer()->get('messenger.transport.suggestions');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return $transport;
    }
}
