<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure\Reading\Ai;

use App\Receipts\Application\ReadReceipt\ReadLineData;
use App\Receipts\Application\ReadReceipt\ReadReceiptData;
use App\Receipts\Application\ReceiptSupermarkets;
use App\Receipts\Domain\ValueObject\LineQuantity;
use App\Receipts\Domain\ValueObject\LineText;
use App\Receipts\Domain\ValueObject\QuantityUnit;
use App\Receipts\Domain\ValueObject\ReadBy;
use App\Receipts\Domain\ValueObject\ReceiptDate;
use App\Receipts\Domain\ValueObject\SupermarketId;
use App\Shared\Domain\Clock;
use App\Shared\Domain\Exception\DomainError;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Asks a vision model on an OpenAI-compatible server to read a receipt as structured JSON
 * (PD-112, PD-113). A technical failure, or an answer that breaks the schema or the receipt rules
 * (PD-66), gives null: one attempt, no retry. The schema and the prompt come from the E10.40 spike.
 */
final readonly class OpenAiCompatibleReceiptAi implements ReceiptAi
{
    public const string PROMPT = <<<'PROMPT'
        You read photos of Spanish supermarket receipts, printed in Spanish or Catalan, and answer only with JSON that follows the given schema.

        - date: the day the receipt was paid, as YYYY-MM-DD. Receipts print it as DD/MM/YYYY, DD/MM/YY or DD-MM-YY; a two-digit year means 20YY. Use null if you cannot read it.
        - totalCents: the total paid (TOTAL, A PAGAR, IMPORT), in euro cents: 42,18 is 4218. Use null if you cannot read it.
        - lines: every product bought and every discount, in the printed order. Leave out totals, taxes (IVA), payment, change and loyalty lines.
          - A product line has kind "product", its text exactly as printed without the price, and the amount paid for the line in cents.
          - unit is "units" with quantity as the number of units (1 when no quantity is printed), or "kg" with quantity as the weight in thousandths of a kg (0,532 kg is 532).
          - A line such as "2 x 1,79" or "2 unitats x 2.45" is not a line of its own: it is the quantity of the product line whose amount is that product (2 x 1,79 = 3,58), printed just above or just below it.
          - A letter or digit printed after the amount or the euro sign (such as "€ 3" or "B") is a tax code, never a quantity.
          - A discount line has kind "discount", its text, a positive amount in cents (-1,23 is 123), and null unit and quantity.
        - Never invent a line, a date or an amount. Leave out what you cannot read.
        PROMPT;

    private const array SCHEMA = [
        'type' => 'object',
        'additionalProperties' => false,
        'required' => ['date', 'totalCents', 'lines'],
        'properties' => [
            'date' => ['type' => ['string', 'null'], 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
            'totalCents' => ['type' => ['integer', 'null'], 'minimum' => 1],
            'lines' => [
                'type' => 'array',
                'maxItems' => 200,
                'items' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['kind', 'text', 'unit', 'quantity', 'amountCents'],
                    'properties' => [
                        'kind' => ['type' => 'string', 'enum' => ['product', 'discount']],
                        'text' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'unit' => ['type' => ['string', 'null'], 'enum' => ['units', 'kg', null]],
                        'quantity' => ['type' => ['integer', 'null'], 'minimum' => 1, 'maximum' => 99999],
                        'amountCents' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
            ],
        ],
    ];

    private const array FIELDS = ['date', 'totalCents', 'lines'];
    private const array LINE_FIELDS = ['kind', 'text', 'unit', 'quantity', 'amountCents'];
    private const int MAX_LINES = 200;

    public function __construct(
        private HttpClientInterface $http,
        private ReceiptPhotoPreparer $preparer,
        private ReceiptSupermarkets $supermarkets,
        private Clock $clock,
        private LoggerInterface $logger,
        private string $baseUrl,
        private string $model,
        private string $apiKey,
        private int $timeoutSeconds,
    ) {
    }

    public function isConfigured(): bool
    {
        return '' !== trim($this->baseUrl);
    }

    public function read(string $photo, SupermarketId $supermarketId): ?ReadReceiptData
    {
        $prepared = $this->preparer->forAi($photo);
        if (null === $prepared) {
            return $this->failed('the photo could not be prepared', $supermarketId);
        }

        try {
            $response = $this->http->request('POST', rtrim($this->baseUrl, '/').'/chat/completions', [
                'headers' => '' === $this->apiKey ? [] : ['Authorization' => 'Bearer '.$this->apiKey],
                'json' => $this->body($prepared, $supermarketId),
                'timeout' => $this->timeoutSeconds,
                'max_duration' => $this->timeoutSeconds,
            ]);
            $status = $response->getStatusCode();
            if ($status < 200 || $status >= 300) {
                return $this->failed('the server answered '.$status, $supermarketId);
            }
            $answer = $response->getContent();
        } catch (ExceptionInterface $exception) {
            return $this->failed('the request failed: '.$exception::class, $supermarketId);
        }

        $content = self::content($answer);
        if (null === $content) {
            return $this->failed('the answer has no JSON content', $supermarketId);
        }

        return $this->reading($content) ?? $this->failed('the answer breaks the schema or the receipt rules', $supermarketId);
    }

    /**
     * @return array<string, mixed>
     */
    private function body(string $jpeg, SupermarketId $supermarketId): array
    {
        $name = $this->supermarkets->namesOf([$supermarketId])[$supermarketId->value()] ?? $supermarketId->value();

        return [
            'model' => $this->model,
            'stream' => false,
            'temperature' => 0,
            'messages' => [
                ['role' => 'system', 'content' => self::PROMPT],
                ['role' => 'user', 'content' => [
                    ['type' => 'text', 'text' => 'Supermarket: '.$name.'.'],
                    ['type' => 'image_url', 'image_url' => ['url' => 'data:image/jpeg;base64,'.base64_encode($jpeg)]],
                ]],
            ],
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => ['name' => 'receipt', 'strict' => true, 'schema' => self::SCHEMA],
            ],
        ];
    }

    /**
     * @return array<mixed>|null the receipt JSON the model wrote
     */
    private static function content(string $answer): ?array
    {
        $content = json_decode($answer, true);
        foreach (['choices', 0, 'message', 'content'] as $key) {
            $content = \is_array($content) ? ($content[$key] ?? null) : null;
        }
        if (!\is_string($content)) {
            return null;
        }
        $receipt = json_decode($content, true);

        return \is_array($receipt) ? $receipt : null;
    }

    /**
     * @param array<mixed> $receipt
     */
    private function reading(array $receipt): ?ReadReceiptData
    {
        if (!self::hasExactly($receipt, self::FIELDS) || !\is_array($receipt['lines']) || !array_is_list($receipt['lines']) || \count($receipt['lines']) > self::MAX_LINES) {
            return null;
        }
        $date = $receipt['date'];
        $total = $receipt['totalCents'];
        if ((null !== $date && !(\is_string($date) && $this->isValidDate($date))) || (null !== $total && (!\is_int($total) || $total < 1))) {
            return null;
        }

        $lines = [];
        foreach ($receipt['lines'] as $line) {
            $read = \is_array($line) ? self::line($line) : null;
            if (null === $read) {
                return null;
            }
            $lines[] = $read;
        }

        return new ReadReceiptData(ReadBy::AI, $date, $total, $lines);
    }

    private function isValidDate(string $date): bool
    {
        try {
            return !ReceiptDate::fromString($date)->isAfter(ReceiptDate::today($this->clock->now()));
        } catch (DomainError) {
            return false;
        }
    }

    /**
     * @param array<mixed> $line
     */
    private static function line(array $line): ?ReadLineData
    {
        if (!self::hasExactly($line, self::LINE_FIELDS) || !\is_string($line['text']) || !\is_int($line['amountCents']) || $line['amountCents'] < 1) {
            return null;
        }
        try {
            $text = LineText::fromString($line['text'])->value();
            if ('discount' === $line['kind']) {
                return null === $line['unit'] && null === $line['quantity']
                    ? new ReadLineData('discount', $text, null, null, $line['amountCents'])
                    : null;
            }
            $unit = \is_string($line['unit']) ? QuantityUnit::tryFrom($line['unit']) : null;
            if ('product' !== $line['kind'] || null === $unit || !\is_int($line['quantity'])) {
                return null;
            }
            $quantity = LineQuantity::of($unit, $line['quantity']);

            return new ReadLineData('product', $text, $quantity->unit()->value, $quantity->value(), $line['amountCents']);
        } catch (DomainError) {
            return null;
        }
    }

    /**
     * @param array<mixed> $object
     * @param list<string> $fields
     */
    private static function hasExactly(array $object, array $fields): bool
    {
        $keys = array_keys($object);
        sort($keys);
        $expected = $fields;
        sort($expected);

        return $keys === $expected;
    }

    private function failed(string $reason, SupermarketId $supermarketId): null
    {
        $this->logger->warning('Receipt not read by the AI: {reason}.', ['reason' => $reason, 'supermarket' => $supermarketId->value()]);

        return null;
    }
}
