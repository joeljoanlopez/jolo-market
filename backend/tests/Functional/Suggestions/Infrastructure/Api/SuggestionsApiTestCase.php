<?php

declare(strict_types=1);

namespace App\Tests\Functional\Suggestions\Infrastructure\Api;

use App\Identity\Domain\Model\Role;
use App\Suggestions\Infrastructure\Ai\OpenAiCompatibleIssueWriter;
use App\Suggestions\Infrastructure\Ai\OpenAiCompatibleTranscriber;
use App\Suggestions\Infrastructure\GitHub\GitHubIssueTracker;
use App\Tests\Support\Identity\AuthenticatedApiClient;
use App\Tests\Support\Suggestions\InMemoryIssueTracker;
use App\Tests\Support\Suggestions\InMemoryIssueWriter;
use App\Tests\Support\Suggestions\InMemoryTranscriber;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * GitHub, the issue AI and the transcription AI are in-memory fakes put in the container before the first request
 * that needs them; the kernel is not rebooted between requests, so they keep their state.
 */
abstract class SuggestionsApiTestCase extends WebTestCase
{
    use AuthenticatedApiClient;

    protected KernelBrowser $client;
    protected InMemoryIssueTracker $tracker;
    protected InMemoryTranscriber $transcriber;
    protected InMemoryIssueWriter $writer;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement('DELETE FROM suggestion');
        $this->resetIdentity();
        $this->activeUser('maria');
        $this->activeUser('joan');
        $this->activeUser('admin', Role::ADMIN);
    }

    protected function start(?InMemoryIssueTracker $tracker = null, ?InMemoryTranscriber $transcriber = null, string $as = 'maria', ?InMemoryIssueWriter $writer = null): void
    {
        $this->tracker = $tracker ?? new InMemoryIssueTracker();
        $this->transcriber = $transcriber ?? new InMemoryTranscriber();
        $this->writer = $writer ?? InMemoryIssueWriter::failing();
        self::getContainer()->set(GitHubIssueTracker::class, $this->tracker);
        self::getContainer()->set(OpenAiCompatibleTranscriber::class, $this->transcriber);
        self::getContainer()->set(OpenAiCompatibleIssueWriter::class, $this->writer);
        $this->logIn($as);
    }

    protected function actAs(string $username): void
    {
        $this->client->getCookieJar()->clear();
        $this->logIn($username);
    }

    /**
     * @param array<string, mixed>|null $body
     */
    protected function send(string $method, string $uri, ?array $body = null): void
    {
        $this->client->request(
            $method,
            $uri,
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'],
            content: null === $body ? null : json_encode($body, \JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return array<mixed>
     */
    protected function json(): array
    {
        $decoded = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }

    protected function assertProblem(int $status): void
    {
        self::assertResponseStatusCodeSame($status);
        self::assertSame($status, $this->json()['status'] ?? null);
    }
}
