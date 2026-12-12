<?php

declare(strict_types=1);

namespace App\Tests\Unit\Suggestions\Infrastructure\Ai;

use App\Suggestions\Domain\ValueObject\SuggestionText;
use App\Suggestions\Domain\ValueObject\SuggestionType;
use App\Suggestions\Infrastructure\Ai\OpenAiCompatibleIssueWriter;
use App\Tests\Support\InMemoryLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OpenAiCompatibleIssueWriterTest extends TestCase
{
    private const string ANSWERS = __DIR__.'/../../../../Fixtures/Suggestions/ai/';
    private const string TEXT = 'Cuando busco café con tilde no me sale nada (secreto)';

    /** @var list<array{method: string, url: string, options: array<mixed>}> */
    private array $requests = [];
    private InMemoryLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new InMemoryLogger();
    }

    #[Test]
    public function it_maps_the_recorded_answer(): void
    {
        $written = $this->writer(new MockResponse(self::answer()))->write($this->text(), null);

        self::assertNotNull($written);
        self::assertSame(SuggestionType::Bug, $written->type);
        self::assertSame('La búsqueda no encuentra productos escritos con tildes', $written->title);
        self::assertSame('Búsqueda y comparación', $written->answers['area']);
        self::assertNull($written->answers['environment']);
        self::assertSame("1. Entro en Buscar.\n2. Escribo \"café\".\n3. No sale nada.", $written->answers['steps']);
    }

    #[Test]
    public function it_asks_once_at_temperature_0_for_the_schema_of_every_type_when_none_was_chosen(): void
    {
        $this->writer(new MockResponse(self::answer()))->write($this->text(), null);

        self::assertCount(1, $this->requests);
        self::assertSame('POST', $this->requests[0]['method']);
        self::assertSame('http://ai.test/v1/chat/completions', $this->requests[0]['url']);
        $body = self::body($this->requests[0]);
        self::assertSame('qwen3:8b', $body['model']);
        self::assertSame(0, $body['temperature']);
        self::assertFalse($body['stream']);
        $schema = self::schema($body);
        self::assertSame(['feature', 'change', 'bug'], self::at($schema, 'properties', 'type', 'enum'));
        self::assertSame(80, self::at($schema, 'properties', 'title', 'maxLength'));
        $required = self::at($schema, 'properties', 'answers', 'required');
        self::assertIsArray($required);
        self::assertContains('problem', $required);
        self::assertContains('current', $required);
        self::assertContains('actual', $required);
        self::assertSame(['type' => 'array', 'items' => ['type' => 'string', 'enum' => [
            'Administrador (ADMIN)', 'Usuario (USER)', 'Propietario de una lista', 'Miembro de una lista', 'Quien despliega o mantiene la instancia',
        ]]], self::at($schema, 'properties', 'answers', 'properties', 'roles'));
        self::assertSame(['type' => ['string', 'null'], 'enum' => ['Producción', 'Desarrollo (local)', null]], self::at($schema, 'properties', 'answers', 'properties', 'environment'));
        self::assertSame(['type' => ['string', 'null']], self::at($schema, 'properties', 'answers', 'properties', 'steps'));
        self::assertStringContainsString(self::TEXT, self::userMessage($body));
        self::assertStringContainsString('Chosen type: none', self::userMessage($body));
    }

    #[Test]
    public function a_chosen_type_restricts_the_schema_to_its_template(): void
    {
        $this->writer(new MockResponse(self::answer()))->write($this->text(), SuggestionType::Bug);

        $body = self::body($this->requests[0]);
        $schema = self::schema($body);
        self::assertSame(['bug'], self::at($schema, 'properties', 'type', 'enum'));
        self::assertSame(['actual', 'expected', 'steps', 'area', 'frequency', 'environment', 'version', 'device', 'logs', 'context'], self::at($schema, 'properties', 'answers', 'required'));
        self::assertStringContainsString('Chosen type: bug', self::userMessage($body));
    }

    #[Test]
    public function it_sends_the_api_key_as_a_bearer_token(): void
    {
        $this->writer(new MockResponse(self::answer()))->write($this->text(), null);

        $headers = $this->requests[0]['options']['headers'] ?? [];
        self::assertIsArray($headers);
        self::assertContains('Authorization: Bearer secret-key', $headers);
    }

    #[Test]
    public function without_a_base_url_it_writes_nothing(): void
    {
        $writer = new OpenAiCompatibleIssueWriter(new MockHttpClient(), $this->logger, '', 'qwen3:8b', '', 120);

        self::assertNull($writer->write($this->text(), null));
        self::assertSame([], $this->logger->records);
    }

    #[Test]
    public function it_is_configured_only_with_a_base_url(): void
    {
        self::assertTrue($this->writer()->isConfigured());
        self::assertFalse((new OpenAiCompatibleIssueWriter(new MockHttpClient(), $this->logger, ' ', 'qwen3:8b', '', 120))->isConfigured());
    }

    #[Test]
    #[DataProvider('failures')]
    public function a_failure_writes_nothing_and_is_logged_without_the_text(MockResponse $response): void
    {
        self::assertNull($this->writer($response)->write($this->text(), null));

        self::assertCount(1, $this->logger->records);
        self::assertStringNotContainsString('secret', json_encode($this->logger->records, \JSON_THROW_ON_ERROR));
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function failures(): iterable
    {
        yield 'server error' => [new MockResponse('{"error":"secreto"}', ['http_code' => 503])];
        yield 'network error' => [new MockResponse((static function (): \Generator {
            yield '';
            throw new TransportException('timeout');
        })())];
        yield 'no content' => [new MockResponse('{"choices":[]}')];
        yield 'content that is not JSON' => [self::completion('El texto (secreto)')];
        yield 'unknown type' => [self::completion(['type' => 'question', 'title' => 'Título', 'answers' => []])];
        yield 'missing title' => [self::completion(['type' => 'bug', 'answers' => []])];
        yield 'blank title' => [self::completion(['type' => 'bug', 'title' => ' ', 'answers' => []])];
        yield 'answers that are not an object' => [self::completion(['type' => 'bug', 'title' => 'Título', 'answers' => 'secreto'])];
        yield 'an answer of the wrong type' => [self::completion(['type' => 'bug', 'title' => 'Título', 'answers' => ['actual' => 3]])];
        yield 'an extra property' => [self::completion(['type' => 'bug', 'title' => 'Título', 'answers' => [], 'author' => 'maria'])];
    }

    private static function completion(mixed $content): MockResponse
    {
        return new MockResponse(json_encode(['choices' => [['message' => ['content' => \is_string($content) ? $content : json_encode($content)]]]], \JSON_THROW_ON_ERROR));
    }

    private function writer(MockResponse ...$responses): OpenAiCompatibleIssueWriter
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return array_shift($responses) ?? throw new \LogicException('Unexpected request.');
        });

        return new OpenAiCompatibleIssueWriter($client, $this->logger, 'http://ai.test/v1/', 'qwen3:8b', 'secret-key', 120);
    }

    private function text(): SuggestionText
    {
        return SuggestionText::fromString(self::TEXT);
    }

    private static function answer(): string
    {
        return (string) file_get_contents(self::ANSWERS.'chat-completion-bug.json');
    }

    /**
     * @param array{options: array<mixed>} $request
     *
     * @return array<string, mixed>
     */
    private static function body(array $request): array
    {
        $body = $request['options']['body'] ?? null;
        self::assertIsString($body);
        $json = json_decode($body, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($json);

        return array_filter($json, \is_string(...), \ARRAY_FILTER_USE_KEY);
    }

    /**
     * @param array<mixed> $value
     */
    private static function at(array $value, string ...$keys): mixed
    {
        foreach ($keys as $key) {
            self::assertIsArray($value);
            self::assertArrayHasKey($key, $value);
            $value = $value[$key];
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<mixed>
     */
    private static function schema(array $body): array
    {
        $format = $body['response_format'] ?? null;
        self::assertIsArray($format);
        self::assertSame('json_schema', $format['type']);
        self::assertIsArray($format['json_schema']);
        self::assertTrue($format['json_schema']['strict']);
        self::assertIsArray($format['json_schema']['schema']);

        return $format['json_schema']['schema'];
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function userMessage(array $body): string
    {
        self::assertIsArray($body['messages']);
        self::assertIsArray($body['messages'][1]);
        self::assertSame('user', $body['messages'][1]['role']);
        self::assertIsString($body['messages'][1]['content']);

        return $body['messages'][1]['content'];
    }
}
