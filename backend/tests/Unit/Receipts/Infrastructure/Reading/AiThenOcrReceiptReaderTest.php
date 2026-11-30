<?php

declare(strict_types=1);

namespace App\Tests\Unit\Receipts\Infrastructure\Reading;

use App\Receipts\Application\ReadReceipt\ReadLineData;
use App\Receipts\Application\ReadReceipt\ReadReceiptData;
use App\Receipts\Domain\ValueObject\PhotoType;
use App\Receipts\Domain\ValueObject\ReadBy;
use App\Receipts\Domain\ValueObject\SupermarketId;
use App\Receipts\Infrastructure\Reading\AiThenOcrReceiptReader;
use App\Tests\Support\InMemoryLogger;
use App\Tests\Support\Receipts\FakeReceiptAi;
use App\Tests\Support\Receipts\FakeReceiptOcr;
use App\Tests\Support\Receipts\FixedReceiptTextParser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The AI first, the OCR as fallback (PD-112), and the OCR again when the AI does not add up (PD-153).
 */
final class AiThenOcrReceiptReaderTest extends TestCase
{
    private InMemoryLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new InMemoryLogger();
    }

    #[Test]
    public function an_ai_answer_that_adds_up_is_kept_without_running_the_ocr(): void
    {
        $ocr = new FakeReceiptOcr('text');

        $data = $this->reader(new FakeReceiptAi(true, self::reading(ReadBy::AI, 100)), $ocr, self::reading(ReadBy::OCR, 100))->read('photo', PhotoType::JPEG, self::mercadona());

        self::assertSame(ReadBy::AI, $data?->readBy);
        self::assertSame(0, $ocr->reads);
    }

    #[Test]
    public function without_an_ai_the_ocr_reads_the_receipt(): void
    {
        $ai = new FakeReceiptAi(false);

        $data = $this->reader($ai, new FakeReceiptOcr('text'), self::reading(ReadBy::OCR, 100))->read('photo', PhotoType::JPEG, self::mercadona());

        self::assertSame(ReadBy::OCR, $data?->readBy);
        self::assertSame(0, $ai->reads);
    }

    #[Test]
    public function a_failed_ai_falls_back_to_the_ocr_even_when_it_does_not_add_up(): void
    {
        $data = $this->reader(new FakeReceiptAi(true, null), new FakeReceiptOcr('text'), self::reading(ReadBy::OCR, 999))->read('photo', PhotoType::JPEG, self::mercadona());

        self::assertSame(ReadBy::OCR, $data?->readBy);
    }

    #[Test]
    public function an_ai_answer_that_does_not_add_up_gives_way_to_an_ocr_reading_that_does(): void
    {
        $data = $this->reader(new FakeReceiptAi(true, self::reading(ReadBy::AI, 999)), new FakeReceiptOcr('text'), self::reading(ReadBy::OCR, 100))->read('photo', PhotoType::JPEG, self::mercadona());

        self::assertSame(ReadBy::OCR, $data?->readBy);
    }

    #[Test]
    public function an_ai_answer_that_does_not_add_up_is_kept_when_the_ocr_does_not_add_up_either(): void
    {
        $data = $this->reader(new FakeReceiptAi(true, self::reading(ReadBy::AI, 999)), new FakeReceiptOcr('text'), self::reading(ReadBy::OCR, 998))->read('photo', PhotoType::JPEG, self::mercadona());

        self::assertSame(ReadBy::AI, $data?->readBy);
    }

    #[Test]
    public function an_ai_answer_without_a_total_is_kept_when_the_ocr_fails(): void
    {
        $data = $this->reader(new FakeReceiptAi(true, self::reading(ReadBy::AI, null)), new FakeReceiptOcr(null), self::reading(ReadBy::OCR, 100))->read('photo', PhotoType::JPEG, self::mercadona());

        self::assertSame(ReadBy::AI, $data?->readBy);
    }

    #[Test]
    public function the_reading_fails_when_both_readers_fail(): void
    {
        self::assertNull($this->reader(new FakeReceiptAi(true, null), new FakeReceiptOcr(null), self::reading(ReadBy::OCR, 100))->read('photo', PhotoType::JPEG, self::mercadona()));
    }

    #[Test]
    public function the_ocr_fails_for_a_supermarket_without_a_parser(): void
    {
        $ocr = new FakeReceiptOcr('text');

        $data = $this->reader(new FakeReceiptAi(false), $ocr, self::reading(ReadBy::OCR, 100))->read('photo', PhotoType::JPEG, SupermarketId::fromString('lidl'));

        self::assertNull($data);
        self::assertSame(0, $ocr->reads);
    }

    #[Test]
    public function an_ocr_text_where_the_parser_finds_nothing_is_a_failure(): void
    {
        $nothing = new ReadReceiptData(ReadBy::OCR, null, null, []);

        self::assertNull($this->reader(new FakeReceiptAi(false), new FakeReceiptOcr('noise'), $nothing)->read('photo', PhotoType::JPEG, self::mercadona()));
    }

    #[Test]
    public function it_logs_who_read_the_receipt_without_its_text(): void
    {
        $this->reader(new FakeReceiptAi(false), new FakeReceiptOcr('SECRET TEXT'), self::reading(ReadBy::OCR, 100))->read('photo', PhotoType::JPEG, self::mercadona());

        $logged = json_encode($this->logger->records, \JSON_THROW_ON_ERROR);
        self::assertStringContainsString('"readBy":"ocr"', $logged);
        self::assertStringNotContainsString('SECRET', $logged);
        self::assertStringNotContainsString('LLET', $logged);
    }

    #[Test]
    public function it_logs_a_reading_by_none_when_both_fail(): void
    {
        $this->reader(new FakeReceiptAi(true, null), new FakeReceiptOcr(null), self::reading(ReadBy::OCR, 100))->read('photo', PhotoType::JPEG, self::mercadona());

        self::assertStringContainsString('"readBy":"none"', json_encode($this->logger->records, \JSON_THROW_ON_ERROR));
    }

    private function reader(FakeReceiptAi $ai, FakeReceiptOcr $ocr, ReadReceiptData $parsed): AiThenOcrReceiptReader
    {
        return new AiThenOcrReceiptReader($ai, $ocr, ['mercadona' => new FixedReceiptTextParser($parsed)], $this->logger);
    }

    private static function mercadona(): SupermarketId
    {
        return SupermarketId::fromString('mercadona');
    }

    private static function reading(ReadBy $readBy, ?int $totalCents): ReadReceiptData
    {
        return new ReadReceiptData($readBy, '2026-11-30', $totalCents, [new ReadLineData('product', 'LLET', 'units', 1, 100)]);
    }
}
