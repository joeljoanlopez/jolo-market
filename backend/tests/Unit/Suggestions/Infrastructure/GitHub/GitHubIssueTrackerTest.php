<?php

declare(strict_types=1);

namespace App\Tests\Unit\Suggestions\Infrastructure\GitHub;

use App\Suggestions\Application\IssueState;
use App\Suggestions\Application\IssueTrackerUnavailable;
use App\Suggestions\Application\TrackedIssue;
use App\Suggestions\Domain\Issue\IssueDraft;
use App\Suggestions\Infrastructure\GitHub\GitHubIssueTracker;
use App\Tests\Support\InMemoryLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Against answers recorded from the GitHub REST API (tests/Fixtures/Suggestions/github/README.md).
 */
final class GitHubIssueTrackerTest extends TestCase
{
    private const string ANSWERS = __DIR__.'/../../../../Fixtures/Suggestions/github/';
    private const string TOKEN = 'github_pat_test';
    private const string REPOSITORY = 'joeljoanlopez/jolo-market';

    /** @var list<array{method: string, url: string, options: array<mixed>}> */
    private array $requests = [];
    private InMemoryLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new InMemoryLogger();
    }

    #[Test]
    public function it_is_configured_with_a_token_and_a_repository(): void
    {
        self::assertTrue($this->tracker()->isConfigured());
        self::assertFalse(new GitHubIssueTracker(new MockHttpClient(), $this->logger, '', self::REPOSITORY)->isConfigured());
        self::assertFalse(new GitHubIssueTracker(new MockHttpClient(), $this->logger, self::TOKEN, ' ')->isConfigured());
    }

    #[Test]
    public function it_opens_an_issue_with_its_title_body_and_labels(): void
    {
        $issue = $this->tracker(new MockResponse(self::answer('created-issue'), ['http_code' => 201]))
            ->open(new IssueDraft('Apartado de sugerencias', 'El texto', ['suggestion']));

        self::assertSame([110, 'https://github.com/joeljoanlopez/jolo-market/issues/110', '[Feature]: Apartado de sugerencias con texto y notas de voz'], [$issue->number(), $issue->url(), $issue->title()]);
        $request = $this->requests[0];
        self::assertSame('POST', $request['method']);
        self::assertSame('https://api.github.com/repos/joeljoanlopez/jolo-market/issues', $request['url']);
        self::assertSame(['title' => 'Apartado de sugerencias', 'body' => 'El texto', 'labels' => ['suggestion']], self::json($request));
        $headers = self::headers($request);
        self::assertContains('Authorization: Bearer '.self::TOKEN, $headers);
        self::assertContains('Accept: application/vnd.github+json', $headers);
        self::assertContains('X-GitHub-Api-Version: 2022-11-28', $headers);
        self::assertContains('User-Agent: jolo-market', $headers);
    }

    #[Test]
    public function the_api_url_can_point_elsewhere(): void
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return new MockResponse(self::answer('created-issue'), ['http_code' => 201]);
        });

        new GitHubIssueTracker($client, $this->logger, self::TOKEN, self::REPOSITORY, 'http://fake-github:8080/')->open(new IssueDraft('Título', 'Cuerpo', ['suggestion']));

        self::assertSame('http://fake-github:8080/repos/joeljoanlopez/jolo-market/issues', $this->requests[0]['url']);
    }

    #[Test]
    public function it_rewrites_an_issue(): void
    {
        $this->tracker(new MockResponse(self::answer('issue-110')))->rewrite(110, new IssueDraft('[Feature]: Sugerencias', "### Problema\n\nTexto", ['enhancement']));

        self::assertSame('PATCH', $this->requests[0]['method']);
        self::assertSame('https://api.github.com/repos/joeljoanlopez/jolo-market/issues/110', $this->requests[0]['url']);
        self::assertSame(['title' => '[Feature]: Sugerencias', 'body' => "### Problema\n\nTexto", 'labels' => ['enhancement']], self::json($this->requests[0]));
    }

    #[Test]
    public function it_reads_the_state_of_each_issue(): void
    {
        $states = $this->tracker(new MockResponse(self::answer('issue-110')), new MockResponse(self::answer('issue-105')))->statesOf([110, 105]);

        self::assertSame([110 => IssueState::Open, 105 => IssueState::Closed], $states);
        self::assertSame(
            ['https://api.github.com/repos/joeljoanlopez/jolo-market/issues/110', 'https://api.github.com/repos/joeljoanlopez/jolo-market/issues/105'],
            array_column($this->requests, 'url'),
        );
    }

    #[Test]
    public function an_issue_that_no_longer_exists_has_no_state(): void
    {
        $states = $this->tracker(new MockResponse('{"message":"Not Found"}', ['http_code' => 404]), new MockResponse('{"message":"This issue was deleted"}', ['http_code' => 410]), new MockResponse(self::answer('issue-110')))
            ->statesOf([1, 2, 110]);

        self::assertSame([110 => IssueState::Open], $states);
    }

    #[Test]
    public function no_issues_need_no_request(): void
    {
        self::assertSame([], $this->tracker()->statesOf([]));
        self::assertSame([], $this->requests);
    }

    #[Test]
    public function it_searches_the_suggestion_issues_of_a_state_newest_first(): void
    {
        $page = $this->tracker(new MockResponse(self::answer('search-closed')))->listSuggestionIssues(IssueState::Closed, 1);

        self::assertSame([103, 74, 73, 67, 66, 65], array_map(static fn (TrackedIssue $issue): int => $issue->number, $page->issues));
        $first = $page->issues[0];
        self::assertSame('[Cambio]: Tickets deben funcionar como las recetas', $first->title);
        self::assertSame(['change'], $first->labels);
        self::assertSame(IssueState::Closed, $first->state);
        self::assertEquals(new \DateTimeImmutable('2026-12-10T12:28:01Z'), $first->createdAt);
        self::assertSame('https://github.com/joeljoanlopez/jolo-market/issues/103', $first->url);
        self::assertFalse($page->hasMore);
        self::assertSame('GET', $this->requests[0]['method']);
        self::assertSame(
            'https://api.github.com/search/issues?q=repo%3Ajoeljoanlopez%2Fjolo-market%20is%3Aissue%20state%3Aclosed%20label%3Aenhancement%2Cchange%2Cbug%2Csuggestion&sort=created&order=desc&per_page=30&page=1',
            $this->requests[0]['url'],
        );
    }

    #[Test]
    public function more_issues_than_the_page_holds_means_there_are_more(): void
    {
        // total_count 6 with 30 per page: the second answer pretends to be page 1 of 30 with 31 results.
        $answer = json_decode(self::answer('search-closed'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($answer);
        $answer['total_count'] = 31;

        self::assertTrue($this->tracker(new MockResponse(json_encode($answer, \JSON_THROW_ON_ERROR)))->listSuggestionIssues(IssueState::Closed, 1)->hasMore);
    }

    #[Test]
    #[DataProvider('failures')]
    public function a_failure_is_unavailable_and_logged_without_the_token(\Closure $tracker): void
    {
        try {
            $tracker($this);
            self::fail('GitHub did not fail.');
        } catch (IssueTrackerUnavailable) {
        }

        self::assertCount(1, $this->logger->records);
        self::assertStringNotContainsString(self::TOKEN, json_encode($this->logger->records, \JSON_THROW_ON_ERROR));
    }

    /**
     * @return iterable<string, array{\Closure(self): mixed}>
     */
    public static function failures(): iterable
    {
        $draft = new IssueDraft('Título', 'Cuerpo', ['suggestion']);

        yield 'open with a revoked token' => [static fn (self $test): mixed => $test->tracker(new MockResponse(self::answer('bad-credentials'), ['http_code' => 401]))->open($draft)];
        yield 'open with a network error' => [static fn (self $test): mixed => $test->tracker(new MockResponse((static function (): \Generator {
            yield '';
            throw new TransportException('Could not resolve host');
        })()))->open($draft)];
        yield 'open with an answer that is not an issue' => [static fn (self $test): mixed => $test->tracker(new MockResponse('{"number":"x"}', ['http_code' => 201]))->open($draft)];
        yield 'rewrite rate limited' => [static function (self $test) use ($draft): mixed {
            $test->tracker(new MockResponse('{"message":"API rate limit exceeded"}', ['http_code' => 403]))->rewrite(110, $draft);

            return null;
        }];
        yield 'states with a server error' => [static fn (self $test): mixed => $test->tracker(new MockResponse('', ['http_code' => 502]))->statesOf([110])];
        yield 'search with a server error' => [static fn (self $test): mixed => $test->tracker(new MockResponse('', ['http_code' => 500]))->listSuggestionIssues(IssueState::Open, 1)];
        yield 'search with a broken answer' => [static fn (self $test): mixed => $test->tracker(new MockResponse('{"items":[{"number":1}]}'))->listSuggestionIssues(IssueState::Open, 1)];
    }

    public function tracker(MockResponse ...$responses): GitHubIssueTracker
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return array_shift($responses) ?? throw new \LogicException('Unexpected request '.$method.' '.$url);
        });

        return new GitHubIssueTracker($client, $this->logger, self::TOKEN, self::REPOSITORY);
    }

    private static function answer(string $name): string
    {
        return (string) file_get_contents(self::ANSWERS.$name.'.json');
    }

    /**
     * @param array{options: array<mixed>} $request
     *
     * @return array<mixed>
     */
    private static function json(array $request): array
    {
        $body = $request['options']['body'] ?? null;
        self::assertIsString($body);
        $json = json_decode($body, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($json);

        return $json;
    }

    /**
     * @param array{options: array<mixed>} $request
     *
     * @return list<string>
     */
    private static function headers(array $request): array
    {
        $headers = $request['options']['headers'] ?? [];
        self::assertIsArray($headers);

        return array_values(array_filter($headers, \is_string(...)));
    }
}
