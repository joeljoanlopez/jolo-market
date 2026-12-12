<?php

declare(strict_types=1);

namespace App\Tests\Functional\Suggestions\Infrastructure\Api;

use App\Tests\Support\Suggestions\InMemoryIssueTracker;
use App\Tests\Support\Suggestions\InMemoryIssueWriter;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class SuggestionsApiTest extends SuggestionsApiTestCase
{
    #[Test]
    public function sending_a_suggestion_opens_its_issue_and_answers_its_id_and_url(): void
    {
        $this->start();

        $this->send('POST', '/api/suggestions', ['text' => 'Quiero ver las ofertas de la semana', 'type' => 'feature']);

        self::assertResponseStatusCodeSame(201);
        $json = $this->json();
        self::assertIsString($json['id'] ?? null);
        self::assertSame(InMemoryIssueTracker::URL.'100', $json['issueUrl'] ?? null);
        self::assertSame(['enhancement'], $this->tracker->draft(100)->labels());
        $transport = self::getContainer()->get('messenger.transport.suggestions');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        self::assertCount(1, $transport->getSent());
    }

    #[Test]
    public function the_type_is_optional(): void
    {
        $this->start();

        $this->send('POST', '/api/suggestions', ['text' => 'Quiero ver las ofertas de la semana']);

        self::assertResponseStatusCodeSame(201);
        self::assertSame(['suggestion'], $this->tracker->draft(100)->labels());
    }

    #[Test]
    public function an_invalid_suggestion_is_422(): void
    {
        $this->start();

        $this->send('POST', '/api/suggestions', ['text' => 'Corto']);
        $this->assertProblem(422);
        $this->send('POST', '/api/suggestions', ['text' => 'Quiero ver las ofertas', 'type' => 'question']);
        $this->assertProblem(422);
        $this->send('POST', '/api/suggestions', ['text' => 12345678901]);
        $this->assertProblem(422);
        $this->send('POST', '/api/suggestions', []);
        $this->assertProblem(422);
    }

    #[Test]
    public function a_github_failure_is_502_and_stores_nothing(): void
    {
        $this->start();
        $this->tracker->failFromNowOn();

        $this->send('POST', '/api/suggestions', ['text' => 'Quiero ver las ofertas de la semana']);

        $this->assertProblem(502);
        $this->send('GET', '/api/suggestions');
        self::assertSame(['items' => []], $this->json());
    }

    #[Test]
    public function the_user_lists_their_own_suggestions_with_the_status_of_their_issue(): void
    {
        $this->start();
        $this->send('POST', '/api/suggestions', ['text' => 'Quiero ver las ofertas de la semana', 'type' => 'bug']);
        $id = $this->json()['id'] ?? null;
        $this->tracker->close(100);
        $this->actAs('joan');
        $this->send('POST', '/api/suggestions', ['text' => 'Una sugerencia de Joan']);
        $this->actAs('maria');

        $this->send('GET', '/api/suggestions');

        self::assertResponseIsSuccessful();
        $items = $this->json()['items'] ?? null;
        self::assertIsArray($items);
        self::assertCount(1, $items);
        self::assertIsArray($items[0]);
        self::assertIsString($items[0]['createdAt']);
        unset($items[0]['createdAt']);
        self::assertSame([
            'id' => $id,
            'title' => 'Quiero ver las ofertas de la semana',
            'type' => 'bug',
            'issueNumber' => 100,
            'issueUrl' => InMemoryIssueTracker::URL.'100',
            'status' => 'closed',
            'rewriteStatus' => 'rewriting',
        ], $items[0]);
    }

    #[Test]
    public function without_github_every_suggestion_endpoint_is_404(): void
    {
        $this->start(InMemoryIssueTracker::notConfigured());

        $this->send('POST', '/api/suggestions', ['text' => 'Quiero ver las ofertas de la semana']);
        $this->assertProblem(404);
        $this->send('GET', '/api/suggestions');
        $this->assertProblem(404);
        $this->client->request('POST', '/api/suggestions/transcriptions', server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $this->assertProblem(404);
        $this->actAs('admin');
        $this->send('GET', '/api/admin/suggestions');
        $this->assertProblem(404);
    }

    #[Test]
    public function the_session_says_whether_suggestions_and_voice_notes_are_enabled(): void
    {
        $this->start();

        $this->send('GET', '/api/auth/me');

        self::assertResponseIsSuccessful();
        self::assertTrue($this->json()['suggestionsEnabled'] ?? null);
        self::assertTrue($this->json()['voiceNotesEnabled'] ?? null);
        self::assertTrue($this->json()['issueRewriteEnabled'] ?? null);
    }

    #[Test]
    public function the_session_says_when_the_issue_rewrite_is_disabled(): void
    {
        $this->start(writer: InMemoryIssueWriter::notConfigured());

        $this->send('GET', '/api/auth/me');

        self::assertTrue($this->json()['suggestionsEnabled'] ?? null);
        self::assertFalse($this->json()['issueRewriteEnabled'] ?? null);
    }

    #[Test]
    public function the_session_says_when_suggestions_are_disabled(): void
    {
        $this->start(InMemoryIssueTracker::notConfigured());

        $this->send('GET', '/api/auth/me');

        self::assertFalse($this->json()['suggestionsEnabled'] ?? null);
        self::assertFalse($this->json()['voiceNotesEnabled'] ?? null);
        self::assertFalse($this->json()['issueRewriteEnabled'] ?? null);
    }
}
