<?php

declare(strict_types=1);

namespace App\Suggestions\Infrastructure\GitHub;

use App\Suggestions\Application\IssueState;
use App\Suggestions\Application\IssueTracker;
use App\Suggestions\Application\IssueTrackerUnavailable;
use App\Suggestions\Application\TrackedIssue;
use App\Suggestions\Application\TrackedIssuePage;
use App\Suggestions\Domain\Issue\IssueDraft;
use App\Suggestions\Domain\Issue\UntemplatedIssue;
use App\Suggestions\Domain\ValueObject\IssueReference;
use App\Suggestions\Domain\ValueObject\SuggestionType;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * The repository's issues through the GitHub REST API, with a fine-grained token that can read and
 * write issues (PD-205). Without the token or the repository it is not configured, and the
 * suggestions are hidden. Any network error, timeout, non-2xx answer or unexpected answer is
 * IssueTrackerUnavailable, logged without the token and without the suggestion's text.
 *
 * SUGGESTIONS_GITHUB_API_URL only changes for the end-to-end stack, which answers with a fake service (PD-213).
 *
 * The suggestion issues are listed with the search API: it is the one that filters by any of several
 * labels (PD-212), and "is:issue" leaves pull requests out. Its index may lag a few seconds behind.
 */
final readonly class GitHubIssueTracker implements IssueTracker
{
    public const string API_URL = 'https://api.github.com';
    private const int TIMEOUT_SECONDS = 10;
    private const int SEARCH_RESULT_LIMIT = 1000;

    public function __construct(
        private HttpClientInterface $http,
        private LoggerInterface $logger,
        private string $token,
        private string $repository,
        private string $apiUrl = self::API_URL,
    ) {
    }

    public function isConfigured(): bool
    {
        return '' !== trim($this->token) && '' !== trim($this->repository);
    }

    public function open(IssueDraft $issue): IssueReference
    {
        $path = '/repos/'.$this->repository().'/issues';
        $created = $this->issueOf($this->json($this->request('POST', $path, self::body($issue)), 'POST', $path), 'POST', $path);

        return IssueReference::of($created->number, $created->url, $created->title);
    }

    public function rewrite(int $number, IssueDraft $issue): void
    {
        $path = '/repos/'.$this->repository().'/issues/'.$number;
        $this->json($this->request('PATCH', $path, self::body($issue)), 'PATCH', $path);
    }

    public function statesOf(array $numbers): array
    {
        // Every request is sent before any answer is read, so they run at the same time.
        $responses = [];
        foreach ($numbers as $number) {
            $responses[$number] = $this->request('GET', '/repos/'.$this->repository().'/issues/'.$number);
        }

        $states = [];
        foreach ($responses as $number => $response) {
            $path = '/repos/'.$this->repository().'/issues/'.$number;
            if (\in_array($this->statusOf($response, 'GET', $path), [404, 410], true)) {
                continue;
            }
            $states[$number] = $this->issueOf($this->json($response, 'GET', $path), 'GET', $path)->state;
        }

        return $states;
    }

    public function listSuggestionIssues(IssueState $state, int $page): TrackedIssuePage
    {
        $labels = implode(',', [...array_map(static fn (SuggestionType $type): string => $type->label(), SuggestionType::cases()), UntemplatedIssue::UNTYPED_LABEL]);
        $path = '/search/issues?'.http_build_query([
            'q' => \sprintf('repo:%s is:issue state:%s label:%s', $this->repository(), $state->value, $labels),
            'sort' => 'created',
            'order' => 'desc',
            'per_page' => TrackedIssuePage::PAGE_SIZE,
            'page' => $page,
        ], '', '&', \PHP_QUERY_RFC3986);
        $answer = $this->json($this->request('GET', $path), 'GET', $path);

        $total = $answer['total_count'] ?? null;
        $items = $answer['items'] ?? null;
        if (!\is_int($total) || !\is_array($items) || !array_is_list($items)) {
            throw $this->failed('the search answer has no total_count or items', 'GET', '/search/issues');
        }
        $issues = array_map(fn (mixed $item): TrackedIssue => $this->issueOf(\is_array($item) ? $item : [], 'GET', '/search/issues'), $items);

        return new TrackedIssuePage($issues, $page * TrackedIssuePage::PAGE_SIZE < min($total, self::SEARCH_RESULT_LIMIT));
    }

    /**
     * @param array<string, mixed>|null $json
     */
    private function request(string $method, string $path, ?array $json = null): ResponseInterface
    {
        $options = [
            'headers' => [
                'Accept' => 'application/vnd.github+json',
                'Authorization' => 'Bearer '.$this->token,
                'X-GitHub-Api-Version' => '2022-11-28',
                'User-Agent' => 'jolo-market',
            ],
            'timeout' => self::TIMEOUT_SECONDS,
            'max_duration' => 2 * self::TIMEOUT_SECONDS,
        ];
        if (null !== $json) {
            $options['json'] = $json;
        }

        try {
            return $this->http->request($method, rtrim($this->apiUrl, '/').$path, $options);
        } catch (ExceptionInterface $exception) {
            throw $this->failed('the request failed: '.$exception::class, $method, $path);
        }
    }

    private function statusOf(ResponseInterface $response, string $method, string $path): int
    {
        try {
            return $response->getStatusCode();
        } catch (ExceptionInterface $exception) {
            throw $this->failed('the request failed: '.$exception::class, $method, $path);
        }
    }

    /**
     * @return array<mixed>
     */
    private function json(ResponseInterface $response, string $method, string $path): array
    {
        $status = $this->statusOf($response, $method, $path);
        if ($status < 200 || $status >= 300) {
            throw $this->failed('GitHub answered '.$status, $method, $path);
        }
        try {
            $json = json_decode($response->getContent(), true);
        } catch (ExceptionInterface $exception) {
            throw $this->failed('the request failed: '.$exception::class, $method, $path);
        }

        return \is_array($json) ? $json : throw $this->failed('the answer is not JSON', $method, $path);
    }

    /**
     * @param array<mixed> $issue
     */
    private function issueOf(array $issue, string $method, string $path): TrackedIssue
    {
        $number = $issue['number'] ?? null;
        $title = $issue['title'] ?? null;
        $url = $issue['html_url'] ?? null;
        $state = \is_string($issue['state'] ?? null) ? IssueState::tryFrom($issue['state']) : null;
        $createdAt = $issue['created_at'] ?? null;
        $labels = $issue['labels'] ?? [];
        if (!\is_int($number) || !\is_string($title) || !\is_string($url) || null === $state || !\is_string($createdAt) || !\is_array($labels)) {
            throw $this->failed('the answer is not an issue', $method, $path);
        }
        try {
            $created = new \DateTimeImmutable($createdAt);
        } catch (\Exception) {
            throw $this->failed('the issue has no valid created_at', $method, $path);
        }
        $names = [];
        foreach ($labels as $label) {
            if (\is_array($label) && \is_string($label['name'] ?? null)) {
                $names[] = $label['name'];
            }
        }

        return new TrackedIssue($number, $title, $names, $state, $created, $url);
    }

    /**
     * @return array{title: string, body: string, labels: list<string>}
     */
    private static function body(IssueDraft $issue): array
    {
        return ['title' => $issue->title(), 'body' => $issue->body(), 'labels' => $issue->labels()];
    }

    private function repository(): string
    {
        return trim($this->repository);
    }

    private function failed(string $reason, string $method, string $path): IssueTrackerUnavailable
    {
        $this->logger->warning('GitHub issue request failed: {reason}.', ['reason' => $reason, 'method' => $method, 'path' => strtok($path, '?')]);

        return IssueTrackerUnavailable::because($reason);
    }
}
