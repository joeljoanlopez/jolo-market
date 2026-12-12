<?php

declare(strict_types=1);

namespace App\Tests\Functional\Suggestions\Infrastructure\Api;

use App\Suggestions\Application\IssueState;
use App\Tests\Support\Suggestions\InMemoryIssueTracker;
use PHPUnit\Framework\Attributes\Test;

final class AdminSuggestionsApiTest extends SuggestionsApiTestCase
{
    #[Test]
    public function an_admin_sees_the_open_suggestion_issues_with_the_author_of_those_sent_from_the_app(): void
    {
        $this->start();
        $this->tracker->addIssue(7, '[Bug]: Falla el login', ['bug'], IssueState::Open, '2026-11-01 09:00:00');
        $this->send('POST', '/api/suggestions', ['text' => 'Quiero ver las ofertas de la semana', 'type' => 'feature']);
        $id = $this->json()['id'] ?? null;
        $this->actAs('admin');

        $this->send('GET', '/api/admin/suggestions');

        self::assertResponseIsSuccessful();
        self::assertSame([
            'items' => [
                ['number' => 100, 'title' => 'Quiero ver las ofertas de la semana', 'type' => 'feature', 'status' => 'open', 'createdAt' => '2026-12-11T10:00:00+00:00', 'issueUrl' => InMemoryIssueTracker::URL.'100', 'author' => 'maria', 'suggestionId' => $id, 'rewriteStatus' => 'rewriting'],
                ['number' => 7, 'title' => '[Bug]: Falla el login', 'type' => 'bug', 'status' => 'open', 'createdAt' => '2026-11-01T09:00:00+00:00', 'issueUrl' => InMemoryIssueTracker::URL.'7', 'author' => null, 'suggestionId' => null, 'rewriteStatus' => null],
            ],
            'hasMore' => false,
        ], $this->json());
    }

    #[Test]
    public function it_filters_by_state_and_pages(): void
    {
        $this->start(as: 'admin');
        for ($number = 1; $number <= 31; ++$number) {
            $this->tracker->addIssue($number, 'Cerrada '.$number, ['change'], IssueState::Closed, \sprintf('2026-11-%02d 09:00:00', $number % 28 + 1));
        }

        $this->send('GET', '/api/admin/suggestions?state=closed&page=2');

        self::assertResponseIsSuccessful();
        self::assertIsArray($this->json()['items']);
        self::assertCount(1, $this->json()['items']);
        self::assertFalse($this->json()['hasMore']);
        $this->send('GET', '/api/admin/suggestions?state=open');
        self::assertSame(['items' => [], 'hasMore' => false], $this->json());
    }

    #[Test]
    public function a_wrong_state_or_page_is_422(): void
    {
        $this->start(as: 'admin');

        $this->send('GET', '/api/admin/suggestions?state=pending');
        $this->assertProblem(422);
        $this->send('GET', '/api/admin/suggestions?page=uno');
        $this->assertProblem(422);
        $this->send('GET', '/api/admin/suggestions?page=0');
        $this->assertProblem(422);
    }

    #[Test]
    public function a_user_who_is_not_an_admin_gets_404(): void
    {
        $this->start();

        $this->send('GET', '/api/admin/suggestions');

        $this->assertProblem(404);
    }

    #[Test]
    public function a_github_failure_is_502(): void
    {
        $this->start(as: 'admin');
        $this->tracker->failFromNowOn();

        $this->send('GET', '/api/admin/suggestions');

        $this->assertProblem(502);
    }
}
