<?php

declare(strict_types=1);

namespace App\Tests\Unit\Receipts\Infrastructure\Reading\Ai;

use App\Receipts\Application\ReadReceipt\ReadLineData;
use App\Receipts\Application\ReadReceipt\ReadReceiptData;
use App\Receipts\Domain\ValueObject\ReadBy;
use App\Receipts\Domain\ValueObject\SupermarketId;
use App\Receipts\Infrastructure\Reading\Ai\OpenAiCompatibleReceiptAi;
use App\Tests\Support\FixedClock;
use App\Tests\Support\InMemoryLogger;
use App\Tests\Support\Receipts\FixedPhotoPreparer;
use App\Tests\Support\Receipts\FixedReceiptSupermarkets;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Against the answers recorded from the product owner's server in the E10.40 spike (PD-112).
 */
final class OpenAiCompatibleReceiptAiTest extends TestCase
{
    private const string ANSWERS = __DIR__.'/../../../../../Fixtures/Receipts/ai/';
    private const string BASE_URL = 'http://ai.test/api';

    private InMemoryLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new InMemoryLogger();
    }

    #[Test]
    public function it_maps_a_recorded_answer_to_a_reading_by_the_ai(): void
    {
        $data = $this->ai(new MockResponse(self::answer('aldi')))->read('photo', SupermarketId::fromString('aldi'));

        self::assertNotNull($data);
        self::assertSame(ReadBy::AI, $data->readBy);
        self::assertSame('2026-11-23', $data->date);
        self::assertSame(1091, $data->totalCents);
        self::assertSame([
            ['product', 'BOMBONES 70% CACAO', 'units', 2, 289],
            ['product', 'SUC TARONJA AMB POLPA', 'units', 3, 358],
            ['product', 'BOMBONS NEW DELICE', 'units', 3, 379],
            ['product', 'CROISSANT DE CREMA CAC', 'units', 3, 65],
        ], self::lines($data));
    }

    #[Test]
    #[DataProvider('recordedAnswers')]
    public function every_recorded_answer_is_a_valid_reading(string $receipt, int $lineCount): void
    {
        $data = $this->ai(new MockResponse(self::answer($receipt)))->read('photo', SupermarketId::fromString($receipt));

        self::assertNotNull($data);
        self::assertCount($lineCount, $data->lines);
    }

    /**
     * @return iterable<array{string, int}>
     */
    public static function recordedAnswers(): iterable
    {
        yield 'mercadona' => ['mercadona', 15];
        yield 'aldi' => ['aldi', 4];
        yield 'bonpreu' => ['bonpreu', 22];
    }

    #[Test]
    public function it_posts_the_prepared_photo_the_supermarket_and_the_schema(): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return new MockResponse(self::answer('aldi'));
        });

        (new OpenAiCompatibleReceiptAi($client, new FixedPhotoPreparer('small-jpeg'), $this->supermarkets(), FixedClock::at('2026-11-30 12:00'), $this->logger, self::BASE_URL, 'vision-model', 'secret-key', 120))
            ->read('photo', SupermarketId::fromString('aldi'));

        self::assertCount(1, $requests);
        self::assertSame('POST', $requests[0]['method']);
        self::assertSame('http://ai.test/api/chat/completions', $requests[0]['url']);
        $options = $requests[0]['options'];
        $headers = self::at($options, 'headers');
        self::assertIsArray($headers);
        self::assertContains('Authorization: Bearer secret-key', $headers);
        $body = json_decode(self::string(self::at($options, 'body')), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('vision-model', self::at($body, 'model'));
        self::assertSame('json_schema', self::at($body, 'response_format', 'type'));
        self::assertSame('Supermarket: Aldi.', self::at($body, 'messages', 1, 'content', 0, 'text'));
        self::assertSame('data:image/jpeg;base64,'.base64_encode('small-jpeg'), self::at($body, 'messages', 1, 'content', 1, 'image_url', 'url'));
        self::assertSame(120.0, self::at($options, 'max_duration'));
    }

    #[Test]
    public function it_sends_no_authorization_without_an_api_key(): void
    {
        $headers = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$headers): MockResponse {
            $headers = self::at($options, 'headers');

            return new MockResponse(self::answer('aldi'));
        });

        (new OpenAiCompatibleReceiptAi($client, new FixedPhotoPreparer('jpeg'), $this->supermarkets(), FixedClock::at('2026-11-30 12:00'), $this->logger, self::BASE_URL, 'vision-model', '', 120))
            ->read('photo', SupermarketId::fromString('aldi'));

        self::assertIsArray($headers);
        self::assertSame([], array_values(array_filter($headers, static fn (mixed $header): bool => \is_string($header) && str_starts_with($header, 'Authorization'))));
    }

    #[Test]
    public function it_is_configured_only_with_a_base_url(): void
    {
        $configured = $this->ai(new MockResponse(''));
        $unconfigured = new OpenAiCompatibleReceiptAi(new MockHttpClient(), new FixedPhotoPreparer('jpeg'), $this->supermarkets(), FixedClock::at('2026-11-30 12:00'), $this->logger, '', '', '', 120);

        self::assertTrue($configured->isConfigured());
        self::assertFalse($unconfigured->isConfigured());
    }

    #[Test]
    #[DataProvider('failures')]
    public function a_technical_failure_or_an_answer_breaking_the_rules_is_a_failure(MockResponse $response): void
    {
        self::assertNull($this->ai($response)->read('photo', SupermarketId::fromString('aldi')));
        self::assertNotSame([], $this->logger->records);
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function failures(): iterable
    {
        yield 'network error' => [new MockResponse('', ['error' => 'Connection refused'])];
        yield 'timeout' => [new MockResponse([''], ['error' => 'Idle timeout reached'])];
        yield 'error status' => [new MockResponse('{"error":"model not found"}', ['http_code' => 404])];
        yield 'body that is not JSON' => [new MockResponse('<html>')];
        yield 'no message content' => [new MockResponse('{"choices":[]}')];
        yield 'content that is not JSON' => [self::content('Sorry, I cannot read it.')];
        yield 'missing total' => [self::content(['date' => null, 'lines' => []])];
        yield 'extra field' => [self::content(['date' => null, 'totalCents' => null, 'lines' => [], 'store' => 'x'])];
        yield 'malformed date' => [self::content(['date' => '23/11/2026', 'totalCents' => null, 'lines' => []])];
        yield 'date in the future' => [self::content(['date' => '2026-12-01', 'totalCents' => null, 'lines' => []])];
        yield 'zero total' => [self::content(['date' => null, 'totalCents' => 0, 'lines' => []])];
        yield 'units without a quantity' => [self::content(['date' => null, 'totalCents' => 100, 'lines' => [self::line(['quantity' => null])]])];
        yield 'too many units' => [self::content(['date' => null, 'totalCents' => 100, 'lines' => [self::line(['quantity' => 1000])]])];
        yield 'unknown unit' => [self::content(['date' => null, 'totalCents' => 100, 'lines' => [self::line(['unit' => 'litres'])]])];
        yield 'unknown kind' => [self::content(['date' => null, 'totalCents' => 100, 'lines' => [self::line(['kind' => 'tax'])]])];
        yield 'empty text' => [self::content(['date' => null, 'totalCents' => 100, 'lines' => [self::line(['text' => '  '])]])];
        yield 'negative amount' => [self::content(['date' => null, 'totalCents' => 100, 'lines' => [self::line(['amountCents' => -123])]])];
        yield 'discount with a quantity' => [self::content(['date' => null, 'totalCents' => 100, 'lines' => [self::line(['kind' => 'discount'])]])];
        yield 'too many lines' => [self::content(['date' => null, 'totalCents' => 100, 'lines' => array_fill(0, 201, self::line([]))])];
    }

    #[Test]
    public function a_photo_that_cannot_be_prepared_is_a_failure(): void
    {
        $ai = new OpenAiCompatibleReceiptAi(new MockHttpClient(new MockResponse(self::answer('aldi'))), new FixedPhotoPreparer(null), $this->supermarkets(), FixedClock::at('2026-11-30 12:00'), $this->logger, self::BASE_URL, 'vision-model', '', 120);

        self::assertNull($ai->read('photo', SupermarketId::fromString('aldi')));
    }

    #[Test]
    public function an_empty_valid_answer_is_a_reading_with_nothing(): void
    {
        $data = $this->ai(self::content(['date' => null, 'totalCents' => null, 'lines' => []]))->read('photo', SupermarketId::fromString('aldi'));

        self::assertEquals(new ReadReceiptData(ReadBy::AI, null, null, []), $data);
    }

    #[Test]
    public function a_weight_and_a_discount_are_read(): void
    {
        $data = $this->ai(self::content(['date' => '2026-11-30', 'totalCents' => 150, 'lines' => [
            ['kind' => 'product', 'text' => ' PLATANO ', 'unit' => 'kg', 'quantity' => 532, 'amountCents' => 200],
            ['kind' => 'discount', 'text' => '50% PLATANO', 'unit' => null, 'quantity' => null, 'amountCents' => 50],
        ]]))->read('photo', SupermarketId::fromString('aldi'));

        self::assertNotNull($data);
        self::assertSame([['product', 'PLATANO', 'kg', 532, 200], ['discount', '50% PLATANO', null, null, 50]], self::lines($data));
    }

    #[Test]
    public function the_log_never_carries_the_receipt_text(): void
    {
        $this->ai(self::content(['date' => null, 'totalCents' => 100, 'lines' => [self::line(['quantity' => null, 'text' => 'SECRET LINE'])]]))
            ->read('photo', SupermarketId::fromString('aldi'));

        self::assertStringNotContainsString('SECRET LINE', json_encode($this->logger->records, \JSON_THROW_ON_ERROR));
    }

    private static function at(mixed $data, string|int ...$path): mixed
    {
        foreach ($path as $key) {
            self::assertIsArray($data);
            self::assertArrayHasKey($key, $data);
            $data = $data[$key];
        }

        return $data;
    }

    private static function string(mixed $value): string
    {
        self::assertIsString($value);

        return $value;
    }

    private function ai(MockResponse $response): OpenAiCompatibleReceiptAi
    {
        return new OpenAiCompatibleReceiptAi(new MockHttpClient($response), new FixedPhotoPreparer('jpeg'), $this->supermarkets(), FixedClock::at('2026-11-30 12:00'), $this->logger, self::BASE_URL, 'vision-model', 'secret-key', 120);
    }

    private function supermarkets(): FixedReceiptSupermarkets
    {
        return new FixedReceiptSupermarkets(['mercadona' => 'Mercadona', 'aldi' => 'Aldi', 'bonpreu' => 'Bonpreu i Esclat'], ['mercadona', 'aldi', 'bonpreu']);
    }

    private static function answer(string $receipt): string
    {
        return (string) file_get_contents(self::ANSWERS.$receipt.'.json');
    }

    /**
     * @param string|array<string, mixed> $content
     */
    private static function content(string|array $content): MockResponse
    {
        $text = \is_string($content) ? $content : json_encode($content, \JSON_THROW_ON_ERROR);

        return new MockResponse(json_encode(['choices' => [['message' => ['role' => 'assistant', 'content' => $text]]]], \JSON_THROW_ON_ERROR));
    }

    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private static function line(array $override): array
    {
        return [...['kind' => 'product', 'text' => 'LLET', 'unit' => 'units', 'quantity' => 1, 'amountCents' => 100], ...$override];
    }

    /**
     * @return list<array{string, string, string|null, int|null, int}>
     */
    private static function lines(ReadReceiptData $data): array
    {
        return array_map(
            static fn (ReadLineData $line): array => [$line->kind, $line->text, $line->unit, $line->quantity, $line->amountCents],
            $data->lines,
        );
    }
}
